<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

// Notas de cargo y de crédito guardadas por POST /api/estadoscuenta/create, en SQLite en memoria
class NotasCargoCreditoApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'notas_test',
            'database.connections.notas_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        DB::purge('notas_test');

        Schema::create('configuracionTesoreria', function (Blueprint $table) {
            $table->integer('idNivel');
            $table->integer('idServicioInscripcion')->nullable();
            $table->integer('idServicioColegiatura')->nullable();
            $table->integer('idServicioNotaCargo')->nullable();
            $table->integer('idServicioNotaCredito')->nullable();
            $table->integer('idServicioRecargo')->nullable();
            $table->integer('idServicioTraspasoSaldos1')->nullable();
        });
        Schema::create('alumno', function (Blueprint $table) {
            $table->integer('uid');
            $table->integer('secuencia');
            $table->integer('idNivel');
            $table->integer('matricula');
        });
        Schema::create('servicio', function (Blueprint $table) {
            $table->integer('idServicio');
            $table->string('descripcion');
            $table->integer('cargoAutomatico')->nullable();
            $table->string('tipoCobro')->nullable();
        });
        Schema::create('edocta', function (Blueprint $table) {
            $table->integer('uid');
            $table->integer('secuencia');
            $table->integer('idServicio');
            $table->integer('consecutivo');
            $table->decimal('importe', 11, 2)->nullable();
            $table->integer('idPeriodo');
            $table->dateTime('fechaMovto')->nullable();
            $table->string('referencia', 20)->nullable();
            $table->integer('idformaPago')->nullable();
            $table->string('cuatrodigitos', 8)->nullable();
            $table->string('tipomovto', 1);
            $table->date('FechaPago')->nullable();
            $table->integer('folio')->nullable();
            $table->integer('uidcajero')->nullable();
            $table->integer('parcialidad')->nullable();
            $table->string('transaccion', 100)->nullable();
            $table->string('tipoOrigen');
            $table->string('identificadorOrigen')->nullable();
        });

        foreach ([4, 5] as $nivel) {
            DB::table('configuracionTesoreria')->insert([
                'idNivel' => $nivel, 'idServicioInscripcion' => 1, 'idServicioColegiatura' => 2,
                'idServicioNotaCargo' => 5, 'idServicioNotaCredito' => 6, 'idServicioRecargo' => 3,
                'idServicioTraspasoSaldos1' => 4,
            ]);
        }
        DB::table('alumno')->insert(['uid' => 1000014, 'secuencia' => 1, 'idNivel' => 5, 'matricula' => 2500001]);
        DB::table('servicio')->insert([
            ['idServicio' => 5, 'descripcion' => 'NOTA DE CARGO', 'cargoAutomatico' => 0, 'tipoCobro' => 'ESPECIFICO'],
            ['idServicio' => 6, 'descripcion' => 'NOTA DE CREDITO', 'cargoAutomatico' => 0, 'tipoCobro' => 'ESPECIFICO'],
        ]);
    }

    private function guardarNota(array $movimiento, array $extra = [])
    {
        return $this->postJson('/api/estadoscuenta/create', array_merge([
            'uid' => 1000014,
            'secuencia' => 1,
            'idPeriodo' => 112,
            'uidcajero' => 1,
            'movimientos' => [$movimiento],
        ], $extra));
    }

    public function test_nota_de_cargo_sin_fecha_se_guarda_como_cargo(): void
    {
        $this->guardarNota(['idServicio' => 5, 'importe' => 350, 'tipomovto' => 'C'])
            ->assertOk()
            ->assertJsonPath('folio', 1);

        $movimientos = DB::table('edocta')->get();
        $this->assertCount(1, $movimientos);
        $this->assertSame('C', $movimientos[0]->tipomovto);
        $this->assertEquals(350, $movimientos[0]->importe);
        $this->assertSame(5, (int) $movimientos[0]->idServicio);
        $this->assertSame('CAJA', $movimientos[0]->tipoOrigen);
        $this->assertNull($movimientos[0]->idformaPago);
        $this->assertStringStartsWith('005000', $movimientos[0]->referencia);
    }

    public function test_nota_de_cargo_sin_tipomovto_se_deduce_del_servicio(): void
    {
        $this->guardarNota(['idServicio' => 5, 'importe' => 100], ['fechaPago' => '2026-12-16'])->assertOk();

        $movimiento = DB::table('edocta')->first();
        $this->assertSame('C', $movimiento->tipomovto);
        $this->assertSame('00500012', $movimiento->referencia);
    }

    public function test_nota_de_credito_sin_fecha_se_guarda_como_abono(): void
    {
        $this->guardarNota(['idServicio' => 6, 'importe' => 500, 'tipomovto' => 'A'])->assertOk();

        $movimientos = DB::table('edocta')->get();
        $this->assertCount(1, $movimientos);
        $this->assertSame('A', $movimientos[0]->tipomovto);
        $this->assertSame(6, (int) $movimientos[0]->idServicio);
    }

    public function test_el_tipo_lo_decide_el_servicio_y_no_la_pantalla(): void
    {
        $this->guardarNota(['idServicio' => 5, 'importe' => 100, 'tipomovto' => 'A'])->assertOk();
        $this->guardarNota(['idServicio' => 6, 'importe' => 40, 'tipomovto' => 'C'])->assertOk();

        $this->assertSame('C', DB::table('edocta')->where('idServicio', 5)->value('tipomovto'));
        $this->assertSame('A', DB::table('edocta')->where('idServicio', 6)->value('tipomovto'));
        $this->assertSame(2, DB::table('edocta')->count());
    }

    public function test_tipomovto_invalido_responde_422(): void
    {
        $this->guardarNota(['idServicio' => 5, 'importe' => 100, 'tipomovto' => 'X'])->assertStatus(422);
        $this->assertSame(0, DB::table('edocta')->count());
    }

    public function test_servicios_de_notas_por_nivel(): void
    {
        DB::table('configuracionTesoreria')->where('idNivel', 4)->update(['idServicioNotaCargo' => null, 'idServicioNotaCredito' => 6]);

        $this->getJson('/api/notas/servicios/4')
            ->assertOk()
            ->assertJsonCount(1, 'servicios')
            ->assertJsonPath('servicios.0.idServicio', 6)
            ->assertJsonPath('servicios.0.tipo', 'A');
    }
}
