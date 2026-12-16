<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

// Duración de sesión por nivel y turno: alta, edición y borrado (SQLite en memoria, columnas reales)
class DuracionSesionApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'duracion_test',
            'database.connections.duracion_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        DB::purge('duracion_test');

        // Como en la base: sin llave primaria ni índice único
        Schema::create('duracionSesion', function (Blueprint $table) {
            $table->unsignedInteger('idNivel')->nullable();
            $table->integer('idTurno')->nullable();
            $table->integer('duracion')->nullable();
        });
        Schema::create('nivel', function (Blueprint $table) {
            $table->unsignedInteger('idNivel')->primary();
            $table->string('descripcion', 40)->nullable();
        });
        Schema::create('turno', function (Blueprint $table) {
            $table->integer('idTurno')->primary();
            $table->string('descripcion', 20)->nullable();
        });
        Schema::create('grupos', function (Blueprint $table) {
            $table->integer('grupoSec')->primary();
            $table->integer('idNivel')->nullable();
            $table->integer('idTurno')->nullable();
        });

        DB::table('nivel')->insert([
            ['idNivel' => 4, 'descripcion' => 'BACHILLERATO'],
            ['idNivel' => 5, 'descripcion' => "LICENCIATURA\r"],
        ]);
        DB::table('turno')->insert([
            ['idTurno' => 0, 'descripcion' => 'TODOS'],
            ['idTurno' => 1, 'descripcion' => 'MATUTINO'],
            ['idTurno' => 2, 'descripcion' => "VESPERTINO\r"],
        ]);
        DB::table('duracionSesion')->insert(['idNivel' => 5, 'idTurno' => 1, 'duracion' => 50]);
        DB::table('grupos')->insert([
            ['grupoSec' => 1, 'idNivel' => 5, 'idTurno' => 1],
            ['grupoSec' => 2, 'idNivel' => 5, 'idTurno' => 1],
            ['grupoSec' => 3, 'idNivel' => 5, 'idTurno' => 2],
        ]);
    }

    public function test_lista_con_descripciones_limpias_y_grupos(): void
    {
        $this->getJson('/api/duracionsesion')->assertOk()
            ->assertExactJson(['duraciones' => [
                ['idNivel' => 5, 'idTurno' => 1, 'duracion' => 50, 'nivel' => 'LICENCIATURA', 'turno' => 'MATUTINO', 'grupos' => 2],
            ], 'status' => 200]);

        // Filtro por nivel; sin resultados es 200 con [] (B11)
        $this->getJson('/api/duracionsesion?idNivel=4')->assertOk()->assertJsonPath('duraciones', []);
    }

    public function test_consultar_una_combinacion(): void
    {
        $this->getJson('/api/duracionsesion/5/1')->assertOk()->assertJsonPath('duracion', 50);
        $this->getJson('/api/duracionsesion/5/2')->assertStatus(404);
    }

    public function test_alta_valida_y_devuelve_el_registro(): void
    {
        $this->postJson('/api/duracionsesion/create', ['idNivel' => 5, 'idTurno' => 2, 'duracion' => 45])->assertOk()
            ->assertJsonPath('duracionSesion.turno', 'VESPERTINO')
            ->assertJsonPath('duracionSesion.duracion', 45)
            ->assertJsonPath('duracionSesion.grupos', 1);
        $this->assertSame(45, (int) DB::table('duracionSesion')->where(['idNivel' => 5, 'idTurno' => 2])->value('duracion'));
    }

    public function test_alta_no_repite_combinacion(): void
    {
        $this->postJson('/api/duracionsesion/create', ['idNivel' => 5, 'idTurno' => 1, 'duracion' => 60])->assertStatus(400)
            ->assertJsonPath('error.idTurno.0', 'Ya hay una duración para LICENCIATURA en el turno MATUTINO; edítala en lugar de agregar otra.');
        $this->assertSame(1, DB::table('duracionSesion')->count());
    }

    public function test_alta_valida_formato_nivel_y_turno(): void
    {
        $casos = [
            [['duracion' => 0], 'error.duracion.0', 'La duración debe ser de al menos 1 minuto.'],
            [['duracion' => 301], 'error.duracion.0', 'La duración no puede pasar de 300 minutos.'],
            [['duracion' => 'cincuenta'], 'error.duracion.0', 'La duración debe ser un número entero de minutos.'],
            [['duracion' => null], 'error.duracion.0', 'Captura la duración en minutos.'],
            [['idNivel' => 9], 'error.idNivel.0', 'El nivel no existe.'],
            [['idTurno' => 0], 'error.idTurno.0', 'Selecciona un turno válido.'],
            [['idTurno' => 7], 'error.idTurno.0', 'Selecciona un turno válido.'],
            [['idNivel' => null], 'error.idNivel.0', 'Selecciona el nivel.'],
        ];
        foreach ($casos as [$cambio, $ruta, $mensaje]) {
            $this->postJson('/api/duracionsesion/create', array_merge(['idNivel' => 4, 'idTurno' => 1, 'duracion' => 50], $cambio))
                ->assertStatus(400)->assertJsonPath($ruta, $mensaje);
        }
        $this->assertSame(1, DB::table('duracionSesion')->count());
    }

    public function test_actualizar_solo_cambia_la_duracion_de_esa_combinacion(): void
    {
        DB::table('duracionSesion')->insert(['idNivel' => 5, 'idTurno' => 2, 'duracion' => 50]);

        $this->putJson('/api/duracionsesion/5/1', ['duracion' => 55])->assertOk()->assertJsonPath('duracionSesion.duracion', 55);
        $this->assertSame(55, (int) DB::table('duracionSesion')->where(['idNivel' => 5, 'idTurno' => 1])->value('duracion'));
        $this->assertSame(50, (int) DB::table('duracionSesion')->where(['idNivel' => 5, 'idTurno' => 2])->value('duracion'));

        // Mismo valor: sigue siendo éxito
        $this->putJson('/api/duracionsesion/5/1', ['duracion' => 55])->assertOk();
        $this->putJson('/api/duracionsesion/5/1', ['duracion' => -5])->assertStatus(400);
        $this->putJson('/api/duracionsesion/4/1', ['duracion' => 50])->assertStatus(404);
    }

    public function test_eliminar_solo_esa_combinacion(): void
    {
        DB::table('duracionSesion')->insert(['idNivel' => 5, 'idTurno' => 2, 'duracion' => 50]);

        $this->deleteJson('/api/duracionsesion/5/1')->assertOk()->assertJsonPath('message', 'Duracion de sesion eliminada');
        $this->assertSame(1, DB::table('duracionSesion')->count());
        $this->deleteJson('/api/duracionsesion/5/1')->assertStatus(404);
    }
}
