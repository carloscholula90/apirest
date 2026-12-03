<?php

namespace App\Http\Controllers\Api\escolar;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Llaves de acceso (WebAuthn) para firmar la captura de calificaciones.
 *
 * Registro: el dispositivo crea la llave y el front manda su identificador (credentialId) y su llave
 * pública (SPKI, base64url); aquí se relacionan con el uid del profesor. El registro exige un permiso que
 * firma el sitio con la sesión del profesor y el secreto compartido SIAWEB_SECRETO_LLAVES (config/siaweb.php).
 *
 * Firma:
 *   1. POST /llavesacceso/reto da un reto aleatorio para ese profesor, grupo y parcial (vence en minutos).
 *   2. El dispositivo firma el reto (navigator.credentials.get) con la huella, rostro o PIN del profesor.
 *   3. POST /llavesacceso/validar verifica la firma con la llave pública guardada: reto, origen, dominio,
 *      verificación del usuario y contador. Si todo cuadra da un folio; todo intento queda en la bitácora.
 *
 * La verificación usa openssl (ES256 y RS256), sin librerías extra.
 */
class LlaveAccesoController extends Controller
{
    // base64url: letras, números, "-" y "_"
    private const FORMATO_CREDENCIAL = '/^[A-Za-z0-9_-]{16,255}$/';
    private const FORMATO_B64URL = '/^[A-Za-z0-9_-]+$/';
    private const ZONA = 'America/Mexico_City';
    private const MINUTOS_RETO = 5;

    // Páginas desde donde se puede firmar: siaweb.com.mx y sus subdominios con HTTPS, y localhost para pruebas
    private const ORIGENES = [
        '#^https://([a-z0-9-]+\.)*siaweb\.com\.mx$#',
        '#^https?://localhost(:\d+)?$#',
    ];

    // Banderas de authenticatorData
    private const BANDERA_PRESENCIA = 0x01;
    private const BANDERA_VERIFICADO = 0x04;

    /**
     * GET /llavesacceso/{uid}
     * Llaves activas del profesor que se pueden verificar (con llave pública). Si no hay, el front pide
     * registrar una.
     */
    public function index($uid)
    {
        $llaves = DB::table('llaveAccesoProfesor')
            ->where('uid', (int) $uid)
            ->where('activo', 1)
            ->whereNotNull('llavePublica')
            ->orderByDesc('fechaRegistro')
            ->select('idLlave', 'credentialId', 'dispositivo', 'contadorFirmas', 'fechaRegistro', 'fechaUltimoUso')
            ->get();

        return $this->returnData('llaves', $llaves, 200);
    }

    /**
     * POST /llavesacceso
     * Body: {uid, permiso, credentialId, llavePublica, dispositivo?}
     * Guarda la llave que el dispositivo aprobó (navigator.credentials.create). llavePublica es la llave en
     * formato SPKI codificada en base64url (response.getPublicKey()). permiso lo firma el sitio con la sesión
     * del profesor (ver permisoValido): sin él nadie puede registrar una llave a nombre de otro.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'uid' => 'required|integer',
            'permiso' => 'required|string|max:300',
            'credentialId' => ['required', 'string', 'regex:' . self::FORMATO_CREDENCIAL],
            'llavePublica' => ['required', 'string', 'max:2000', 'regex:' . self::FORMATO_B64URL],
            'dispositivo' => 'nullable|string|max:100',
        ], [
            'credentialId.regex' => 'El identificador de la llave debe ser alfanumérico (base64url) de 16 a 255 caracteres.',
            'permiso.required' => 'Falta el permiso de la sesión para registrar la llave; vuelve a entrar a SIAWEB.',
            'llavePublica.required' => 'Tu navegador no entregó la llave pública; actualízalo e inténtalo de nuevo.',
            'llavePublica.regex' => 'La llave pública no tiene un formato válido.',
        ]);

        if ($validator->fails()) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, $validator->errors());
        }

        $secreto = (string) config('siaweb.secreto_llaves');
        if (strlen($secreto) < 32) {
            // Sin secreto no hay forma de saber quién registra: no se acepta ninguna llave
            return $this->returnEstatus('El registro de llaves de acceso no está configurado en la API.', 503, null);
        }
        $motivo = $this->motivoPermisoInvalido((string) $request->permiso, (int) $request->uid, $secreto);
        if ($motivo) {
            return $this->returnEstatus($motivo, 403, null);
        }

        if (!$this->llavePublicaPem($request->llavePublica)) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, [
                'llavePublica' => ['La llave pública no es válida; usa una llave ES256 o RS256.'],
            ]);
        }

        if (!DB::table('persona')->where('uid', (int) $request->uid)->exists()) {
            return $this->returnEstatus('La persona no existe', 404, null);
        }

        if (DB::table('llaveAccesoProfesor')->where('credentialId', $request->credentialId)->exists()) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, [
                'credentialId' => ['Esta llave ya está registrada.'],
            ]);
        }

        try {
            $idLlave = DB::table('llaveAccesoProfesor')->insertGetId([
                'uid' => (int) $request->uid,
                'credentialId' => $request->credentialId,
                'llavePublica' => $request->llavePublica,
                'dispositivo' => $request->filled('dispositivo') ? mb_strtoupper(trim($request->dispositivo), 'UTF-8') : null,
                'activo' => 1,
                'contadorFirmas' => 0,
                'fechaRegistro' => Carbon::now(self::ZONA),
            ]);
        } catch (QueryException $e) {
            return $this->returnEstatus('No se pudo registrar la llave', 500, null);
        }

        $llave = DB::table('llaveAccesoProfesor')->where('idLlave', $idLlave)
            ->select('idLlave', 'uid', 'credentialId', 'dispositivo', 'fechaRegistro')->first();

        return $this->returnData('llave', $llave, 201);
    }

    /**
     * POST /llavesacceso/reto
     * Body: {uid, grupoSec, parcial}
     * Da el reto que el dispositivo debe firmar. Vale para ese profesor, grupo y parcial, una sola vez y
     * por pocos minutos.
     */
    public function reto(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'uid' => 'required|integer',
            'grupoSec' => 'required|integer',
            'parcial' => 'required|integer|between:0,3',
        ], [
            'parcial.between' => 'El parcial va de 1 a 3; 0 es la calificación final directa.',
        ]);
        if ($validator->fails()) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, $validator->errors());
        }

        $uid = (int) $request->uid;
        if (!DB::table('grupos')->where('gruposec', (int) $request->grupoSec)->where('uidProfesor', $uid)->exists()) {
            return $this->returnEstatus('El grupo no está asignado a este profesor.', 403, null);
        }

        $ahora = Carbon::now(self::ZONA);
        // Limpieza: los retos de más de un día ya no sirven para nada
        DB::table('retoFirmaCalificaciones')->where('fechaCreacion', '<', $ahora->copy()->subDay()->format('Y-m-d H:i:s'))->delete();

        $reto = $this->aB64url(random_bytes(32));
        DB::table('retoFirmaCalificaciones')->insert([
            'reto' => $reto,
            'uid' => $uid,
            'grupoSec' => (int) $request->grupoSec,
            'parcial' => (int) $request->parcial,
            'fechaCreacion' => $ahora->format('Y-m-d H:i:s'),
        ]);

        return $this->returnData('reto', [
            'reto' => $reto,
            'vence' => $ahora->copy()->addMinutes(self::MINUTOS_RETO)->format('Y-m-d H:i:s'),
        ], 200);
    }

    /**
     * POST /llavesacceso/validar
     * Body: {uid, credentialId, grupoSec, parcial, reto, clientDataJSON, authenticatorData, firma}
     * (los tres últimos tal como los da navigator.credentials.get, en base64url).
     * Verifica la firma y la registra en la bitácora (aprobada o rechazada).
     */
    public function validar(Request $request)
    {
        $b64 = ['required', 'string', 'regex:' . self::FORMATO_B64URL];
        $validator = Validator::make($request->all(), [
            'uid' => 'required|integer',
            'credentialId' => 'required|string|max:255',
            'grupoSec' => 'required|integer',
            'parcial' => 'required|integer|between:0,3',
            'reto' => array_merge($b64, ['max:64']),
            'clientDataJSON' => array_merge($b64, ['max:4000']),
            'authenticatorData' => array_merge($b64, ['max:4000']),
            'firma' => array_merge($b64, ['max:2000']),
        ], [
            'parcial.between' => 'El parcial va de 1 a 3; 0 es la calificación final directa.',
            'reto.required' => 'Falta el reto de la firma.',
            'firma.required' => 'Falta la firma del dispositivo.',
        ]);

        if ($validator->fails()) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, $validator->errors());
        }

        $uid = (int) $request->uid;
        $grupoSec = (int) $request->grupoSec;
        $parcial = (int) $request->parcial;
        $ahora = Carbon::now(self::ZONA);
        $llave = DB::table('llaveAccesoProfesor')->where('credentialId', $request->credentialId)->first();

        $contador = null;
        $motivo = $this->motivoRechazo($request, $llave, $uid, $grupoSec, $parcial, $ahora, $contador);

        $bitacora = [
            'uid' => $uid,
            'idLlave' => $llave->idLlave ?? null,
            'credentialId' => $request->credentialId,
            'grupoSec' => $grupoSec,
            'parcial' => $parcial,
            'ip' => $request->ip(),
            'fechaFirma' => $ahora->format('Y-m-d H:i:s'),
        ];

        $folio = 'FC-' . $ahora->format('ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));

        if (!$motivo) {
            $aprobada = DB::transaction(function () use ($llave, $request, $ahora, $bitacora, $folio, $contador) {
                // El reto se gasta aquí y solo si sigue sin usar: dos envíos simultáneos no pasan los dos
                $gastado = DB::table('retoFirmaCalificaciones')
                    ->where('reto', $request->reto)
                    ->whereNull('fechaUso')
                    ->update(['fechaUso' => $ahora->format('Y-m-d H:i:s')]);
                if ($gastado !== 1) {
                    return false;
                }
                DB::table('llaveAccesoProfesor')->where('idLlave', $llave->idLlave)->update([
                    'fechaUltimoUso' => $ahora->format('Y-m-d H:i:s'),
                    'contadorFirmas' => $contador,
                ]);
                DB::table('bitacoraFirmaCalificaciones')->insert($bitacora + ['resultado' => 'APROBADA', 'folio' => $folio]);
                return true;
            });
            if (!$aprobada) {
                $motivo = 'El reto ya se usó; vuelve a firmar.';
            }
        }

        if ($motivo) {
            DB::table('bitacoraFirmaCalificaciones')->insert($bitacora + ['resultado' => 'RECHAZADA', 'motivo' => $motivo]);
            return $this->returnEstatus('Firma rechazada', 403, ['firma' => [$motivo]]);
        }

        return $this->returnData('firma', [
            'folio' => $folio,
            'fechaFirma' => $ahora->format('Y-m-d H:i:s'),
            'idLlave' => (int) $llave->idLlave,
            'dispositivo' => $llave->dispositivo,
        ], 200);
    }

    /**
     * GET /llavesacceso/{uid}/bitacora
     * Historial de firmas del profesor, de la más reciente a la más antigua. Filtro opcional ?grupoSec=
     */
    public function bitacora(Request $request, $uid)
    {
        $consulta = DB::table('bitacoraFirmaCalificaciones')
            ->where('uid', (int) $uid)
            ->orderByDesc('fechaFirma')
            ->orderByDesc('idFirma')
            ->select('idFirma', 'grupoSec', 'parcial', 'folio', 'resultado', 'motivo', 'fechaFirma');

        if ($request->filled('grupoSec')) {
            $consulta->where('grupoSec', (int) $request->grupoSec);
        }

        return $this->returnData('bitacora', $consulta->limit(200)->get(), 200);
    }

    // ---------------------------------------------------------------- Verificación

    /**
     * Revisa la firma en orden; regresa el primer problema (motivo del rechazo) o null si es válida.
     * Si es válida deja en $contador el contador que reportó el dispositivo.
     */
    private function motivoRechazo(Request $request, $llave, int $uid, int $grupoSec, int $parcial, Carbon $ahora, ?int &$contador): ?string
    {
        if (!$llave) {
            return 'La llave no está registrada.';
        }
        if ((int) $llave->uid !== $uid) {
            return 'La llave no pertenece a este profesor.';
        }
        if (!(int) $llave->activo) {
            return 'La llave está desactivada.';
        }
        if (!DB::table('grupos')->where('gruposec', $grupoSec)->where('uidProfesor', $uid)->exists()) {
            return 'El grupo no está asignado a este profesor.';
        }
        $pem = $llave->llavePublica ? $this->llavePublicaPem($llave->llavePublica) : null;
        if (!$pem) {
            return 'La llave se registró sin llave pública válida; crea una llave nueva.';
        }

        // El reto lo dio el servidor para este profesor, grupo y parcial, no ha vencido y no se ha usado
        $reto = DB::table('retoFirmaCalificaciones')->where('reto', $request->reto)->first();
        if (!$reto || (int) $reto->uid !== $uid || (int) $reto->grupoSec !== $grupoSec || (int) $reto->parcial !== $parcial) {
            return 'El reto no corresponde a esta firma.';
        }
        if ($reto->fechaUso !== null) {
            return 'El reto ya se usó; vuelve a firmar.';
        }
        if (Carbon::parse($reto->fechaCreacion, self::ZONA)->addMinutes(self::MINUTOS_RETO)->lt($ahora)) {
            return 'El reto ya venció; vuelve a firmar.';
        }

        // clientDataJSON: lo arma el navegador con el tipo de operación, el reto y la página que pidió la firma
        $clientDataJSON = $this->deB64url($request->clientDataJSON);
        $cliente = $clientDataJSON === null ? null : json_decode($clientDataJSON, true);
        if (!is_array($cliente) || ($cliente['type'] ?? null) !== 'webauthn.get') {
            return 'Los datos del navegador no son de una firma.';
        }
        if (!hash_equals($request->reto, (string) ($cliente['challenge'] ?? ''))) {
            return 'La firma no es del reto que dio el servidor.';
        }
        $origen = (string) ($cliente['origin'] ?? '');
        if (!$this->origenPermitido($origen)) {
            return 'La firma no se hizo desde SIAWEB.';
        }

        // authenticatorData: hash del dominio (32 bytes) + banderas (1) + contador (4) + ...
        $autenticador = $this->deB64url($request->authenticatorData);
        if ($autenticador === null || strlen($autenticador) < 37) {
            return 'Los datos del dispositivo no son válidos.';
        }
        $dominio = (string) parse_url($origen, PHP_URL_HOST);
        if (!hash_equals(hash('sha256', $dominio, true), substr($autenticador, 0, 32))) {
            return 'La llave no es de este sitio.';
        }
        $banderas = ord($autenticador[32]);
        if (!($banderas & self::BANDERA_PRESENCIA) || !($banderas & self::BANDERA_VERIFICADO)) {
            return 'El dispositivo no verificó al profesor con huella, rostro o PIN.';
        }

        // La firma cubre authenticatorData + SHA-256(clientDataJSON)
        $firma = $this->deB64url($request->firma);
        if ($firma === null || openssl_verify($autenticador . hash('sha256', $clientDataJSON, true), $firma, $pem, OPENSSL_ALGO_SHA256) !== 1) {
            return 'La firma no es válida para esta llave.';
        }

        // El contador del dispositivo siempre crece; algunos (p. ej. llaves sincronizadas) siempre mandan 0
        $contador = unpack('N', substr($autenticador, 33, 4))[1];
        $anterior = (int) $llave->contadorFirmas;
        if (($contador !== 0 || $anterior !== 0) && $contador <= $anterior) {
            return 'El contador de la llave no avanzó; posible llave clonada.';
        }

        return null;
    }

    /**
     * Permiso de registro: base64url("registro-llave|uid|vence") + "." + base64url(HMAC-SHA256(secreto, datos)).
     * Lo arma el sitio con el uid de la sesión; regresa el motivo del rechazo o null si es válido.
     */
    private function motivoPermisoInvalido(string $permiso, int $uid, string $secreto): ?string
    {
        $partes = explode('.', $permiso);
        $datos = count($partes) === 2 ? $this->deB64url($partes[0]) : null;
        $firma = count($partes) === 2 ? $this->deB64url($partes[1]) : null;
        if ($datos === null || $firma === null || !hash_equals(hash_hmac('sha256', $datos, $secreto, true), $firma)) {
            return 'El permiso para registrar la llave no es válido; vuelve a entrar a SIAWEB.';
        }
        $campos = explode('|', $datos);
        if (count($campos) !== 3 || $campos[0] !== 'registro-llave' || (int) $campos[1] !== $uid) {
            return 'El permiso para registrar la llave es de otro usuario.';
        }
        if ((int) $campos[2] < Carbon::now(self::ZONA)->getTimestamp()) {
            return 'El permiso para registrar la llave ya venció; recarga la página.';
        }
        return null;
    }

    private function origenPermitido(string $origen): bool
    {
        foreach (self::ORIGENES as $patron) {
            if (preg_match($patron, $origen)) {
                return true;
            }
        }
        return false;
    }

    /** Llave pública SPKI (base64url) a PEM, solo si openssl la reconoce como EC P-256 o RSA. */
    private function llavePublicaPem(string $b64url): ?string
    {
        $der = $this->deB64url($b64url);
        if ($der === null || $der === '') {
            return null;
        }
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
        $llave = @openssl_pkey_get_public($pem);
        if ($llave === false) {
            return null;
        }
        $detalle = openssl_pkey_get_details($llave);
        $esEc256 = $detalle['type'] === OPENSSL_KEYTYPE_EC && ($detalle['ec']['curve_name'] ?? '') === 'prime256v1';
        $esRsa = $detalle['type'] === OPENSSL_KEYTYPE_RSA && $detalle['bits'] >= 2048;
        return ($esEc256 || $esRsa) ? $pem : null;
    }

    private function aB64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private function deB64url(string $texto): ?string
    {
        $bytes = base64_decode(strtr($texto, '-_', '+/'), true);
        return $bytes === false ? null : $bytes;
    }
}
