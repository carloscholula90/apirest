<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

// Llaves de acceso (WebAuthn) y bitácora de firmas, en SQLite en memoria usando la migración real
class LlaveAccesoApiTest extends TestCase
{
    private const LLAVE = 'AbC123_def-456GhI789jkl';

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

        DB::table('persona')->insert([['uid' => 100, 'nombre' => 'PROFESOR A'], ['uid' => 200, 'nombre' => 'PROFESOR B']]);
        DB::table('grupos')->insert([['gruposec' => 12625, 'uidProfesor' => 100], ['gruposec' => 99999, 'uidProfesor' => 200]]);
    }

    private function registrar(array $extra = [])
    {
        return $this->postJson('/api/llavesacceso', array_merge(
            ['uid' => 100, 'credentialId' => self::LLAVE, 'llavePublica' => 'pQECAyYgASFYI', 'dispositivo' => 'windows hello'], $extra));
    }

    public function test_registra_la_llave_y_la_relaciona_con_el_uid(): void
    {
        $this->registrar()->assertStatus(201)->assertJsonPath('llave.credentialId', self::LLAVE);

        $llave = DB::table('llaveAccesoProfesor')->first();
        $this->assertSame(100, (int) $llave->uid);
        $this->assertSame('WINDOWS HELLO', $llave->dispositivo);
        $this->assertNotNull($llave->fechaRegistro);

        $lista = $this->getJson('/api/llavesacceso/100')->assertOk()->json('llaves');
        $this->assertCount(1, $lista);
        $this->assertArrayNotHasKey('llavePublica', $lista[0]);
        $this->assertSame([], $this->getJson('/api/llavesacceso/200')->json('llaves'));
    }

    public function test_rechaza_registros_invalidos(): void
    {
        $this->registrar(['credentialId' => 'con espacios y !!'])->assertStatus(400);
        $this->registrar(['credentialId' => 'corta'])->assertStatus(400);
        $this->registrar(['uid' => 555])->assertStatus(404);
        $this->registrar()->assertStatus(201);
        $this->registrar(['uid' => 200])->assertStatus(400)->assertJsonFragment(['Esta llave ya está registrada.']);
    }

    public function test_firma_aprobada_deja_folio_fecha_y_bitacora(): void
    {
        $this->registrar();

        $firma = $this->postJson('/api/llavesacceso/validar', ['uid' => 100, 'credentialId' => self::LLAVE, 'grupoSec' => 12625, 'parcial' => 2, 'contadorFirmas' => 5])
            ->assertOk()->json('firma');

        $this->assertMatchesRegularExpression('/^FC-\d{6}-[0-9A-F]{8}$/', $firma['folio']);
        $llave = DB::table('llaveAccesoProfesor')->first();
        $this->assertSame(5, (int) $llave->contadorFirmas);
        $this->assertNotNull($llave->fechaUltimoUso);

        $bitacora = $this->getJson('/api/llavesacceso/100/bitacora')->assertOk()->json('bitacora');
        $this->assertSame('APROBADA', $bitacora[0]['resultado']);
        $this->assertSame($firma['folio'], $bitacora[0]['folio']);
        $this->assertNotNull($bitacora[0]['fechaFirma']);
    }

    public function test_firmas_rechazadas_quedan_en_bitacora_con_motivo(): void
    {
        $this->registrar();
        $base = ['uid' => 100, 'credentialId' => self::LLAVE, 'grupoSec' => 12625, 'parcial' => 2];

        $this->postJson('/api/llavesacceso/validar', array_merge($base, ['credentialId' => 'NoRegistrada_12345678']))->assertStatus(403);
        $this->postJson('/api/llavesacceso/validar', array_merge($base, ['uid' => 200, 'grupoSec' => 99999]))->assertStatus(403);
        $this->postJson('/api/llavesacceso/validar', array_merge($base, ['grupoSec' => 99999]))->assertStatus(403);
        $this->postJson('/api/llavesacceso/validar', array_merge($base, ['contadorFirmas' => 3]))->assertOk();
        $this->postJson('/api/llavesacceso/validar', array_merge($base, ['contadorFirmas' => 3]))->assertStatus(403);
        DB::table('llaveAccesoProfesor')->update(['activo' => 0]);
        $this->postJson('/api/llavesacceso/validar', $base)->assertStatus(403);

        $motivos = DB::table('bitacoraFirmaCalificaciones')->where('resultado', 'RECHAZADA')->orderBy('idFirma')->pluck('motivo')->all();
        $this->assertSame([
            'La llave no está registrada.',
            'La llave no pertenece a este profesor.',
            'El grupo no está asignado a este profesor.',
            'El contador de la llave no avanzó; posible llave clonada.',
            'La llave está desactivada.',
        ], $motivos);
        $this->assertSame(1, DB::table('bitacoraFirmaCalificaciones')->where('resultado', 'APROBADA')->count());
        $this->assertNull(DB::table('bitacoraFirmaCalificaciones')->where('resultado', 'RECHAZADA')->value('folio'));
    }

    public function test_valida_campos_de_la_firma(): void
    {
        $this->postJson('/api/llavesacceso/validar', ['uid' => 100, 'credentialId' => self::LLAVE, 'grupoSec' => 12625, 'parcial' => 4])->assertStatus(400);
        $this->postJson('/api/llavesacceso/validar', ['uid' => 100])->assertStatus(400);
        $this->assertSame(0, DB::table('bitacoraFirmaCalificaciones')->count());
    }
}
