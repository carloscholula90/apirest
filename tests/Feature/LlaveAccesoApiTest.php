<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\FirmaWebAuthnDePrueba;
use Tests\TestCase;

// Llaves de acceso (WebAuthn) y bitácora de firmas, en SQLite en memoria usando las migraciones reales
class LlaveAccesoApiTest extends TestCase
{
    use FirmaWebAuthnDePrueba;

    private const LLAVE = 'AbC123_def-456GhI789jkl';
    private string $publica;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'llaves_test',
            'database.connections.llaves_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
        ]);
        DB::purge('llaves_test');

        Schema::create('persona', function (Blueprint $table) {
            $table->unsignedInteger('uid')->primary();
            $table->string('nombre');
        });
        Schema::create('grupos', function (Blueprint $table) {
            $table->integer('gruposec');
            $table->unsignedInteger('uidProfesor')->nullable();
        });

        (require base_path('database/migrations/2026_11_25_000001_create_llave_acceso_tables.php'))->up();
        (require base_path('database/migrations/2026_12_02_000001_add_fecha_uso_to_bitacora_firma.php'))->up();
        (require base_path('database/migrations/2026_12_02_000002_create_reto_firma_calificaciones_table.php'))->up();

        DB::table('persona')->insert([['uid' => 100, 'nombre' => 'PROFESOR A'], ['uid' => 200, 'nombre' => 'PROFESOR B']]);
        DB::table('grupos')->insert([['gruposec' => 12625, 'uidProfesor' => 100], ['gruposec' => 99999, 'uidProfesor' => 200]]);

        $this->publica = $this->crearLlaveDispositivo();
        Carbon::setTestNow(Carbon::parse('2026-12-02 10:00:00', 'America/Mexico_City'));
        config(['siaweb.secreto_llaves' => self::SECRETO]);
    }

    private const SECRETO = 'secreto-de-prueba-de-al-menos-32-caracteres';

    // Lo que arma la pantalla (ccaPermisoRegistroLlave) con el uid de la sesión
    private function permiso(int $uid, int $horas = 8, string $secreto = self::SECRETO, string $tipo = 'registro-llave'): string
    {
        $datos = $tipo . '|' . $uid . '|' . (Carbon::now()->getTimestamp() + $horas * 3600);
        return $this->b64url($datos) . '.' . $this->b64url(hash_hmac('sha256', $datos, $secreto, true));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function registrar(array $extra = [])
    {
        $datos = array_merge(['uid' => 100, 'credentialId' => self::LLAVE, 'llavePublica' => $this->publica, 'dispositivo' => 'windows hello'], $extra);
        if (!array_key_exists('permiso', $datos)) {
            $datos['permiso'] = $this->permiso((int) $datos['uid']);
        }
        return $this->postJson('/api/llavesacceso', $datos);
    }

    public function test_solo_se_registra_una_llave_con_permiso_de_la_sesion_del_mismo_profesor(): void
    {
        $casos = [
            'El permiso para registrar la llave no es válido; vuelve a entrar a SIAWEB.' => [
                $this->permiso(100, 8, 'otro-secreto-que-no-es-el-del-servidor-xx'),
                'basura',
                $this->permiso(100) . 'x',
            ],
            'El permiso para registrar la llave es de otro usuario.' => [
                $this->permiso(200),
                $this->permiso(100, 8, self::SECRETO, 'otra-cosa'),
            ],
            'El permiso para registrar la llave ya venció; recarga la página.' => [$this->permiso(100, -1)],
        ];
        foreach ($casos as $mensaje => $permisos) {
            foreach ($permisos as $permiso) {
                $this->registrar(['permiso' => $permiso])->assertStatus(403)->assertJsonPath('message', $mensaje);
            }
        }
        $this->registrar(['permiso' => null])->assertStatus(400)
            ->assertJsonFragment(['Falta el permiso de la sesión para registrar la llave; vuelve a entrar a SIAWEB.']);
        $this->assertSame(0, DB::table('llaveAccesoProfesor')->count());

        $this->registrar()->assertStatus(201);
    }

    public function test_sin_secreto_configurado_no_se_registra_ninguna_llave(): void
    {
        config(['siaweb.secreto_llaves' => null]);
        $this->registrar()->assertStatus(503);
        config(['siaweb.secreto_llaves' => 'corto']);
        $this->registrar(['permiso' => $this->permiso(100, 8, 'corto')])->assertStatus(503);
        $this->assertSame(0, DB::table('llaveAccesoProfesor')->count());
    }

    private function pedirReto(int $grupoSec = 12625, int $parcial = 2, int $uid = 100): string
    {
        return $this->postJson('/api/llavesacceso/reto', ['uid' => $uid, 'grupoSec' => $grupoSec, 'parcial' => $parcial])
            ->assertOk()->json('reto.reto');
    }

    private function validar(array $firma, array $extra = [])
    {
        return $this->postJson('/api/llavesacceso/validar', array_merge(
            ['uid' => 100, 'credentialId' => self::LLAVE, 'grupoSec' => 12625, 'parcial' => 2], $firma, $extra));
    }

    private function ultimoMotivo(): ?string
    {
        return DB::table('bitacoraFirmaCalificaciones')->orderByDesc('idFirma')->value('motivo');
    }

    public function test_registra_la_llave_y_la_relaciona_con_el_uid(): void
    {
        $this->registrar()->assertStatus(201)->assertJsonPath('llave.credentialId', self::LLAVE);

        $llave = DB::table('llaveAccesoProfesor')->first();
        $this->assertSame(100, (int) $llave->uid);
        $this->assertSame('WINDOWS HELLO', $llave->dispositivo);
        $this->assertSame($this->publica, $llave->llavePublica);

        $lista = $this->getJson('/api/llavesacceso/100')->assertOk()->json('llaves');
        $this->assertCount(1, $lista);
        $this->assertArrayNotHasKey('llavePublica', $lista[0]);
        $this->assertSame([], $this->getJson('/api/llavesacceso/200')->json('llaves'));
    }

    public function test_rechaza_registros_invalidos(): void
    {
        $this->registrar(['credentialId' => 'con espacios y !!'])->assertStatus(400);
        $this->registrar(['credentialId' => 'corta'])->assertStatus(400);
        $this->registrar(['llavePublica' => null])->assertStatus(400);
        $this->registrar(['llavePublica' => 'pQECAyYgASFYI'])->assertStatus(400)
            ->assertJsonFragment(['La llave pública no es válida; usa una llave ES256 o RS256.']);
        $this->registrar(['uid' => 555])->assertStatus(404);
        $this->registrar()->assertStatus(201);
        $this->registrar(['uid' => 200])->assertStatus(400)->assertJsonFragment(['Esta llave ya está registrada.']);
    }

    public function test_las_llaves_sin_llave_publica_no_se_ofrecen_para_firmar(): void
    {
        DB::table('llaveAccesoProfesor')->insert(['uid' => 100, 'credentialId' => 'LlaveVieja_SinPublica01', 'llavePublica' => null, 'activo' => 1, 'contadorFirmas' => 0]);
        $this->assertSame([], $this->getJson('/api/llavesacceso/100')->json('llaves'));

        $this->validar($this->firmaDispositivo($this->pedirReto()), ['credentialId' => 'LlaveVieja_SinPublica01'])->assertStatus(403);
        $this->assertSame('La llave se registró sin llave pública válida; crea una llave nueva.', $this->ultimoMotivo());
    }

    public function test_el_reto_solo_se_da_para_grupos_del_profesor(): void
    {
        $this->postJson('/api/llavesacceso/reto', ['uid' => 100, 'grupoSec' => 99999, 'parcial' => 2])->assertStatus(403);
        $this->postJson('/api/llavesacceso/reto', ['uid' => 100, 'grupoSec' => 12625, 'parcial' => 5])->assertStatus(400);
        $reto = $this->pedirReto();
        $this->assertSame(43, strlen($reto));
        $this->assertNotSame($reto, $this->pedirReto());
    }

    public function test_firma_valida_deja_folio_contador_y_bitacora(): void
    {
        $this->registrar();
        $reto = $this->pedirReto();

        $firma = $this->validar($this->firmaDispositivo($reto, ['contador' => 5]))->assertOk()->json('firma');

        $this->assertMatchesRegularExpression('/^FC-\d{6}-[0-9A-F]{8}$/', $firma['folio']);
        $llave = DB::table('llaveAccesoProfesor')->first();
        $this->assertSame(5, (int) $llave->contadorFirmas);
        $this->assertNotNull($llave->fechaUltimoUso);
        $this->assertNotNull(DB::table('retoFirmaCalificaciones')->where('reto', $reto)->value('fechaUso'));

        $bitacora = $this->getJson('/api/llavesacceso/100/bitacora')->assertOk()->json('bitacora');
        $this->assertSame('APROBADA', $bitacora[0]['resultado']);
        $this->assertSame($firma['folio'], $bitacora[0]['folio']);
    }

    public function test_la_misma_firma_no_se_puede_mandar_dos_veces(): void
    {
        $this->registrar();
        $firma = $this->firmaDispositivo($this->pedirReto());

        $this->validar($firma)->assertOk();
        $this->validar($firma)->assertStatus(403);
        $this->assertSame('El reto ya se usó; vuelve a firmar.', $this->ultimoMotivo());
    }

    public function test_rechaza_firmas_que_no_se_pueden_verificar(): void
    {
        $this->registrar();
        $casos = [
            'La firma no es válida para esta llave.' => [['alterar' => true], []],
            'La firma no es del reto que dio el servidor.' => [['challenge' => $this->b64url(random_bytes(32))], []],
            'Los datos del navegador no son de una firma.' => [['tipo' => 'webauthn.create'], []],
            'La firma no se hizo desde SIAWEB.' => [['origen' => 'https://siaweb.com.mx.otro-sitio.com'], []],
            'La llave no es de este sitio.' => [['dominio' => 'otro-sitio.com'], []],
            'El dispositivo no verificó al profesor con huella, rostro o PIN.' => [['banderas' => 0x01], []],
        ];
        foreach ($casos as $motivo => [$ajustes, $extra]) {
            $this->validar($this->firmaDispositivo($this->pedirReto(), $ajustes), $extra)->assertStatus(403);
            $this->assertSame($motivo, $this->ultimoMotivo());
        }

        // Una firma con otra llave privada (alguien que solo conoce el credentialId)
        $reto = $this->pedirReto();
        $this->crearLlaveDispositivo();
        $this->validar($this->firmaDispositivo($reto))->assertStatus(403);
        $this->assertSame('La firma no es válida para esta llave.', $this->ultimoMotivo());

        $this->assertSame(0, DB::table('bitacoraFirmaCalificaciones')->where('resultado', 'APROBADA')->count());
        $this->assertSame(0, DB::table('bitacoraFirmaCalificaciones')->whereNotNull('folio')->count());
    }

    public function test_el_reto_es_de_un_profesor_grupo_y_parcial_y_vence(): void
    {
        $this->registrar();

        // Reto de otro parcial
        $this->validar($this->firmaDispositivo($this->pedirReto(12625, 3)))->assertStatus(403);
        $this->assertSame('El reto no corresponde a esta firma.', $this->ultimoMotivo());

        // Reto inventado
        $this->validar($this->firmaDispositivo($this->b64url(random_bytes(32))))->assertStatus(403);
        $this->assertSame('El reto no corresponde a esta firma.', $this->ultimoMotivo());

        // Reto vencido (5 minutos)
        $reto = $this->pedirReto();
        Carbon::setTestNow(Carbon::parse('2026-12-02 10:06:00', 'America/Mexico_City'));
        $this->validar($this->firmaDispositivo($reto))->assertStatus(403);
        $this->assertSame('El reto ya venció; vuelve a firmar.', $this->ultimoMotivo());
    }

    public function test_rechazos_de_llave_y_contador(): void
    {
        $this->registrar();

        $this->validar($this->firmaDispositivo($this->pedirReto()), ['credentialId' => 'NoRegistrada_12345678'])->assertStatus(403);
        $this->assertSame('La llave no está registrada.', $this->ultimoMotivo());

        $this->validar($this->firmaDispositivo($this->pedirReto(99999, 2, 200)), ['uid' => 200, 'grupoSec' => 99999])->assertStatus(403);
        $this->assertSame('La llave no pertenece a este profesor.', $this->ultimoMotivo());

        $this->validar($this->firmaDispositivo($this->pedirReto(), ['contador' => 3]))->assertOk();
        $this->validar($this->firmaDispositivo($this->pedirReto(), ['contador' => 3]))->assertStatus(403);
        $this->assertSame('El contador de la llave no avanzó; posible llave clonada.', $this->ultimoMotivo());

        DB::table('llaveAccesoProfesor')->update(['activo' => 0]);
        $this->validar($this->firmaDispositivo($this->pedirReto(), ['contador' => 9]))->assertStatus(403);
        $this->assertSame('La llave está desactivada.', $this->ultimoMotivo());

        $this->assertNull(DB::table('bitacoraFirmaCalificaciones')->where('resultado', 'RECHAZADA')->value('folio'));
    }

    public function test_llaves_que_siempre_reportan_contador_cero(): void
    {
        $this->registrar();
        $this->validar($this->firmaDispositivo($this->pedirReto(), ['contador' => 0]))->assertOk();
        $this->validar($this->firmaDispositivo($this->pedirReto(), ['contador' => 0]))->assertOk();
    }

    public function test_valida_campos_de_la_firma(): void
    {
        $this->postJson('/api/llavesacceso/validar', ['uid' => 100, 'credentialId' => self::LLAVE, 'grupoSec' => 12625, 'parcial' => 4])->assertStatus(400);
        $this->postJson('/api/llavesacceso/validar', ['uid' => 100, 'credentialId' => self::LLAVE, 'grupoSec' => 12625, 'parcial' => 2])->assertStatus(400)
            ->assertJsonFragment(['Falta la firma del dispositivo.']);
        $this->validar(['reto' => 'a', 'clientDataJSON' => 'no es base64!', 'authenticatorData' => 'x', 'firma' => 'y'])->assertStatus(400);
        $this->assertSame(0, DB::table('bitacoraFirmaCalificaciones')->count());
    }
}
