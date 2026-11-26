<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

// Ventanas de captura por nivel, periodo y parcial, en SQLite en memoria
class FechasCapturaApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'fechas_test',
            'database.connections.fechas_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        DB::purge('fechas_test');

        Schema::create('periodo', function (Blueprint $t) { $t->integer('idNivel'); $t->integer('idPeriodo'); });
        Schema::create('fechasCaptura', function (Blueprint $t) {
            $t->integer('idNivel'); $t->integer('idPeriodo'); $t->integer('parcial');
            $t->date('fechaInicio'); $t->date('fechaFin');
            $t->timestamp('fechaAlta')->nullable(); $t->timestamp('fechaModificacion')->nullable();
            $t->primary(['idNivel', 'idPeriodo', 'parcial']);
        });
        DB::table('periodo')->insert([['idNivel' => 5, 'idPeriodo' => 112], ['idNivel' => 4, 'idPeriodo' => 112]]);
        DB::table('fechasCaptura')->insert(['idNivel' => 4, 'idPeriodo' => 112, 'parcial' => 1, 'fechaInicio' => '2026-09-01', 'fechaFin' => '2026-09-05']);

        Carbon::setTestNow(Carbon::parse('2026-10-28 10:00:00', 'America/Mexico_City'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function tresParciales(): array
    {
        return ['fechas' => [
            ['parcial' => 2, 'fechaInicio' => '2026-10-26', 'fechaFin' => '2026-11-01'],
            ['parcial' => 1, 'fechaInicio' => '2026-09-21', 'fechaFin' => '2026-09-27'],
            ['parcial' => 3, 'fechaInicio' => '2026-11-23', 'fechaFin' => '2026-11-29'],
        ]];
    }

    public function test_guarda_las_ventanas_y_regresa_su_estado_de_hoy(): void
    {
        $lista = $this->putJson('/api/fechascaptura/5/112', $this->tresParciales())->assertOk()->json('fechasCaptura');

        $this->assertSame([1, 2, 3], array_column($lista, 'parcial'));
        $this->assertSame(['CERRADO', 'ABIERTO', 'PROXIMO'], array_column($lista, 'estado'));
        $this->assertSame($lista, $this->getJson('/api/fechascaptura/5/112')->assertOk()->json('fechasCaptura'));
        // Otro nivel no se toca
        $this->assertSame(1, DB::table('fechasCaptura')->where('idNivel', 4)->count());
    }

    public function test_reemplaza_todas_las_ventanas_del_periodo(): void
    {
        $this->putJson('/api/fechascaptura/5/112', $this->tresParciales())->assertOk();
        $this->putJson('/api/fechascaptura/5/112', ['fechas' => [['parcial' => 1, 'fechaInicio' => '2026-12-01', 'fechaFin' => '2026-12-05']]])->assertOk();

        $this->assertSame(1, DB::table('fechasCaptura')->where('idNivel', 5)->count());
        $this->putJson('/api/fechascaptura/5/112', ['fechas' => []])->assertOk()->assertJson(['fechasCaptura' => []]);
    }

    public function test_rechaza_fechas_invalidas_o_encimadas(): void
    {
        $this->putJson('/api/fechascaptura/5/112', ['fechas' => [['parcial' => 1, 'fechaInicio' => '2026-09-27', 'fechaFin' => '2026-09-21']]])
            ->assertStatus(400)->assertJsonFragment(['En el parcial 1 la fecha final es anterior a la inicial.']);
        $this->putJson('/api/fechascaptura/5/112', ['fechas' => [
            ['parcial' => 1, 'fechaInicio' => '2026-09-21', 'fechaFin' => '2026-10-30'],
            ['parcial' => 2, 'fechaInicio' => '2026-10-26', 'fechaFin' => '2026-11-01'],
        ]])->assertStatus(400)->assertJsonFragment(['El parcial 2 empieza antes de que termine el parcial 1.']);
        $this->putJson('/api/fechascaptura/5/112', ['fechas' => [['parcial' => 4, 'fechaInicio' => '2026-09-21', 'fechaFin' => '2026-09-27']]])->assertStatus(400);
        $this->putJson('/api/fechascaptura/5/112', ['fechas' => [['parcial' => 1, 'fechaInicio' => '21/09/2026', 'fechaFin' => '2026-09-27']]])->assertStatus(400);
        $this->putJson('/api/fechascaptura/5/999', $this->tresParciales())->assertStatus(404);
        $this->assertSame(0, DB::table('fechasCaptura')->where('idNivel', 5)->count());
    }

    public function test_elimina_la_ventana_de_un_parcial(): void
    {
        $this->putJson('/api/fechascaptura/5/112', $this->tresParciales())->assertOk();
        $this->deleteJson('/api/fechascaptura/5/112/3')->assertOk();
        $this->deleteJson('/api/fechascaptura/5/112/3')->assertStatus(404);
        $this->assertSame([1, 2], DB::table('fechasCaptura')->where('idNivel', 5)->orderBy('parcial')->pluck('parcial')->map('intval')->all());
    }
}
