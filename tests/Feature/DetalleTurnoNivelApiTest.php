<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

// Días del turno (dtlTurno) sin nivel, en SQLite en memoria con las columnas reales de siaweb_pruebas
// (dtlTurno ya no tiene idNivel: los días del turno aplican a todos los niveles)
class DetalleTurnoNivelApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'turno_test',
            'database.connections.turno_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        DB::purge('turno_test');

        Schema::create('turno', function (Blueprint $table) {
            $table->integer('idTurno');
            $table->string('descripcion');
            $table->string('letra')->nullable();
            $table->integer('parciales')->nullable();
        });
        Schema::create('dtlTurno', function (Blueprint $table) {
            $table->increments('idDtlTurno');
            $table->integer('idTurno');
            $table->string('diaSemana');
            $table->time('horaInicio');
            $table->time('horaFin');
        });

        DB::table('turno')->insert(['idTurno' => 1, 'descripcion' => 'MATUTINO', 'letra' => 'M', 'parciales' => 3]);
        DB::table('dtlTurno')->insert(['idDtlTurno' => 1, 'idTurno' => 1, 'diaSemana' => '2', 'horaInicio' => '08:00:00', 'horaFin' => '13:30:00']);
    }

    private function alta(array $datos)
    {
        return $this->postJson('/api/detallesturno/create', array_merge(['idTurno' => 1, 'diaSemana' => 3, 'horaInicio' => '07:00', 'horaFin' => '14:00'], $datos));
    }

    public function test_alta_sin_nivel_y_un_registro_por_dia(): void
    {
        $this->alta([])->assertOk()->assertJsonPath('detalleTurno.diaSemana', '3')
            ->assertJsonMissingPath('detalleTurno.idNivel');

        // El mismo día no se repite en el turno
        $this->alta([])->assertStatus(400)->assertJsonFragment(['message' => 'El dia ya tiene horario en este turno, no se permite el empalme de dias']);
        $this->alta(['diaSemana' => 'LUNES'])->assertStatus(400);

        // Si alguien todavía manda idNivel se ignora: no se valida contra nivel ni se guarda
        $this->alta(['diaSemana' => 4, 'idNivel' => 99])->assertOk()->assertJsonMissingPath('detalleTurno.idNivel');

        $this->assertSame(['2', '3', '4'], DB::table('dtlTurno')->where('idTurno', 1)->orderBy('diaSemana')->pluck('diaSemana')->all());
    }

    public function test_consulta_regresa_todos_los_dias_del_turno(): void
    {
        DB::table('dtlTurno')->insert(['idTurno' => 1, 'diaSemana' => '3', 'horaInicio' => '07:00:00', 'horaFin' => '14:00:00']);

        $dias = $this->getJson('/api/detallesturno/1')->assertOk()->json('detallesTurno');
        $this->assertSame(['2', '3'], array_column($dias, 'diaSemana'));
        $this->assertArrayNotHasKey('idNivel', $dias[0]);

        // ?idNivel ya no filtra
        $this->assertCount(2, $this->getJson('/api/detallesturno/1?idNivel=5')->json('detallesTurno'));
    }

    public function test_editar_valida_empalme_en_el_turno(): void
    {
        $this->alta([])->assertOk();
        $id = DB::table('dtlTurno')->where('diaSemana', '3')->value('idDtlTurno');

        $this->putJson('/api/detallesturno/'.$id, ['idTurno' => 1, 'diaSemana' => 3, 'horaInicio' => '08:00', 'horaFin' => '12:00'])
            ->assertOk()->assertJsonMissingPath('detalleTurno.idNivel');
        $this->assertSame('08:00', substr(DB::table('dtlTurno')->where('idDtlTurno', $id)->value('horaInicio'), 0, 5));

        // Moverlo al lunes choca con el que ya existe
        $this->putJson('/api/detallesturno/'.$id, ['idTurno' => 1, 'diaSemana' => 2, 'horaInicio' => '08:00', 'horaFin' => '12:00'])
            ->assertStatus(400);
    }

    public function test_turnos_detalles_sin_nivel(): void
    {
        $turno = collect($this->getJson('/api/turnos/detalles?idNivel=5')->assertOk()->json('turnos'))->firstWhere('idTurno', 1);

        $this->assertCount(1, $turno['diasTurno']);
        $this->assertArrayNotHasKey('idNivel', $turno['diasTurno'][0]);
        $this->assertSame('08:00 - 13:30', $turno['horario']);
    }
}
