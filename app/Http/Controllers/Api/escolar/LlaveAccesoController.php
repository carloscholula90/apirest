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
 * Al aprobarse el registro en el dispositivo, el front manda el identificador alfanumérico de la llave
 * (credentialId, base64url) y aquí se relaciona con el uid del profesor. En cada firma se valida que ese
 * identificador pertenezca al profesor, que esté activo y que el grupo sea suyo; todo intento queda en la
 * bitácora con su fecha.
 *
 * Pendiente: la verificación criptográfica de la firma (reto + llave pública) necesita una librería de
 * WebAuthn en el servidor; esta API valida la relación uid ↔ llave y deja la bitácora.
 */
class LlaveAccesoController extends Controller
{
    // base64url: letras, números, "-" y "_"
    private const FORMATO_CREDENCIAL = '/^[A-Za-z0-9_-]{16,255}$/';
    private const ZONA = 'America/Mexico_City';

    /**
     * GET /llavesacceso/{uid}
     * Llaves activas del profesor. Sirve al front para decidir si pide registrar una llave o firmar.
     */
    public function index($uid)
    {
        $llaves = DB::table('llaveAccesoProfesor')
            ->where('uid', (int) $uid)
            ->where('activo', 1)
            ->orderByDesc('fechaRegistro')
            ->select('idLlave', 'credentialId', 'dispositivo', 'contadorFirmas', 'fechaRegistro', 'fechaUltimoUso')
            ->get();

        return $this->returnData('llaves', $llaves, 200);
    }

    /**
     * POST /llavesacceso
     * Body: {uid, credentialId, llavePublica?, dispositivo?}
     * Guarda la llave que el dispositivo aprobó (navigator.credentials.create).
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'uid' => 'required|integer',
            'credentialId' => ['required', 'string', 'regex:' . self::FORMATO_CREDENCIAL],
            'llavePublica' => 'nullable|string',
            'dispositivo' => 'nullable|string|max:100',
        ], [
            'credentialId.regex' => 'El identificador de la llave debe ser alfanumérico (base64url) de 16 a 255 caracteres.',
        ]);

        if ($validator->fails()) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, $validator->errors());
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
     * POST /llavesacceso/validar
     * Body: {uid, credentialId, grupoSec, parcial, contadorFirmas?}
     * Valida la firma de una captura y la registra en la bitácora (aprobada o rechazada).
     */
    public function validar(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'uid' => 'required|integer',
            'credentialId' => 'required|string|max:255',
            'grupoSec' => 'required|integer',
            'parcial' => 'required|integer|between:0,3',
            'contadorFirmas' => 'nullable|integer|min:0',
        ], [
            'parcial.between' => 'El parcial va de 1 a 3; 0 es la calificación final directa.',
        ]);

        if ($validator->fails()) {
            return $this->returnEstatus('Error en la validacion de los datos', 400, $validator->errors());
        }

        $uid = (int) $request->uid;
        $llave = DB::table('llaveAccesoProfesor')->where('credentialId', $request->credentialId)->first();

        // Se revisa en orden y el primer problema es el motivo del rechazo
        $motivo = null;
        if (!$llave) {
            $motivo = 'La llave no está registrada.';
        } elseif ((int) $llave->uid !== $uid) {
            $motivo = 'La llave no pertenece a este profesor.';
        } elseif (!(int) $llave->activo) {
            $motivo = 'La llave está desactivada.';
        } elseif (!DB::table('grupos')->where('gruposec', (int) $request->grupoSec)->where('uidProfesor', $uid)->exists()) {
            $motivo = 'El grupo no está asignado a este profesor.';
        } elseif ($request->filled('contadorFirmas') && (int) $request->contadorFirmas > 0
            && (int) $request->contadorFirmas <= (int) $llave->contadorFirmas) {
            // El contador del dispositivo siempre crece; si no, la llave pudo haberse copiado
            $motivo = 'El contador de la llave no avanzó; posible llave clonada.';
        }

        // Hora de México: el folio y la vigencia de la firma se comparan con esta fecha
        $ahora = Carbon::now(self::ZONA);
        $bitacora = [
            'uid' => $uid,
            'idLlave' => $llave->idLlave ?? null,
            'credentialId' => $request->credentialId,
            'grupoSec' => (int) $request->grupoSec,
            'parcial' => (int) $request->parcial,
            'ip' => $request->ip(),
            'fechaFirma' => $ahora,
        ];

        if ($motivo) {
            DB::table('bitacoraFirmaCalificaciones')->insert($bitacora + ['resultado' => 'RECHAZADA', 'motivo' => $motivo]);
            return $this->returnEstatus('Firma rechazada', 403, ['credentialId' => [$motivo]]);
        }

        $folio = 'FC-' . $ahora->format('ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));

        DB::transaction(function () use ($llave, $request, $ahora, $bitacora, $folio) {
            $cambios = ['fechaUltimoUso' => $ahora];
            if ($request->filled('contadorFirmas')) {
                $cambios['contadorFirmas'] = (int) $request->contadorFirmas;
            }
            DB::table('llaveAccesoProfesor')->where('idLlave', $llave->idLlave)->update($cambios);
            DB::table('bitacoraFirmaCalificaciones')->insert($bitacora + ['resultado' => 'APROBADA', 'folio' => $folio]);
        });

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
}
