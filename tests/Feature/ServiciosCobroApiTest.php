<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

// Catálogo de servicios (/servicioscobro) con tipoCobro, mostrarFichaPago y obligatorio, en SQLite en memoria
class ServiciosCobroApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'servicios_test',
            'database.connections.servicios_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        DB::purge('servicios_test');

        // Mismas columnas que servicio en siaweb_pruebas
        Schema::create('servicio', function (Blueprint $table) {
            $table->increments('idServicio');
            $table->string('descripcion', 80)->nullable();
            $table->tinyInteger('efectivo')->nullable();
            $table->tinyInteger('tarjeta')->nullable();
            $table->boolean('cargoAutomatico')->nullable();
            $table->tinyInteger('tipoEdoCta')->nullable();
            $table->dateTime('fechaAlta')->nullable();
            $table->dateTime('fechaModificacion')->nullable();
            $table->string('usuarioModifica', 100)->nullable();
            $table->string('tipoCobro')->nullable();
            $table->boolean('mostrarFichaPago')->default(0);
            $table->boolean('obligatorio')->nullable();
        });

        DB::table('servicio')->insert([
            ['idServicio' => 1, 'descripcion' => 'INSCRIPCION', 'efectivo' => 1, 'tarjeta' => 1, 'cargoAutomatico' => 0, 'tipoEdoCta' => 1, 'tipoCobro' => 'SECUENCIAL', 'mostrarFichaPago' => 1, 'obligatorio' => 1],
            ['idServicio' => 5, 'descripcion' => 'NOTA DE CARGO', 'efectivo' => 1, 'tarjeta' => 0, 'cargoAutomatico' => 0, 'tipoEdoCta' => 1, 'tipoCobro' => 'ESPECIFICO', 'mostrarFichaPago' => 0, 'obligatorio' => 0],
        ]);
    }

    private function base(array $extra = []): array
    {
        return array_merge(['descripcion' => 'constancia nueva', 'efectivo' => 1, 'tarjeta' => 1, 'cargoAutomatico' => 0, 'tipoEdoCta' => 1], $extra);
    }

    public function test_index_incluye_los_tres_campos(): void
    {
        $lista = $this->getJson('/api/servicioscobro')->assertOk()->json();

        $this->assertSame('SECUENCIAL', $lista[0]['tipoCobro']);
        $this->assertSame('S', $lista[0]['mostrarFichaPago']);
        $this->assertSame('S', $lista[0]['obligatorio']);
        $this->assertSame('N', $lista[1]['obligatorio']);
    }

    public function test_alta_con_los_campos(): void
    {
        $this->postJson('/api/servicioscobro/create', $this->base(['tipoCobro' => 'especifico', 'mostrarFichaPago' => 'S', 'obligatorio' => true]))->assertOk();

        $nuevo = DB::table('servicio')->where('idServicio', 6)->first();
        $this->assertSame('CONSTANCIA NUEVA', $nuevo->descripcion);
        $this->assertSame('ESPECIFICO', $nuevo->tipoCobro);
        $this->assertEquals(1, $nuevo->mostrarFichaPago);
        $this->assertEquals(1, $nuevo->obligatorio);
    }

    public function test_alta_sin_los_campos_sigue_funcionando(): void
    {
        $this->postJson('/api/servicioscobro/create', $this->base())->assertOk();

        $nuevo = DB::table('servicio')->where('idServicio', 6)->first();
        $this->assertNull($nuevo->tipoCobro);
        $this->assertEquals(0, $nuevo->mostrarFichaPago);
        $this->assertEquals(0, $nuevo->obligatorio);
    }

    public function test_actualiza_en_servicio_y_respeta_lo_que_no_llega(): void
    {
        // Solo cambia obligatorio; tipoCobro y mostrarFichaPago se quedan como estaban
        $this->putJson('/api/servicioscobro', $this->base(['idServicio' => 1, 'descripcion' => 'INSCRIPCION', 'obligatorio' => 0]))->assertOk();

        $s = DB::table('servicio')->where('idServicio', 1)->first();
        $this->assertEquals(0, $s->obligatorio);
        $this->assertSame('SECUENCIAL', $s->tipoCobro);
        $this->assertEquals(1, $s->mostrarFichaPago);

        $this->putJson('/api/servicioscobro', $this->base(['idServicio' => 1, 'descripcion' => 'INSCRIPCION', 'tipoCobro' => 'ESPECIFICO', 'mostrarFichaPago' => 'N']))->assertOk();
        $s = DB::table('servicio')->where('idServicio', 1)->first();
        $this->assertSame('ESPECIFICO', $s->tipoCobro);
        $this->assertEquals(0, $s->mostrarFichaPago);
    }

    public function test_valida_valores(): void
    {
        $this->postJson('/api/servicioscobro/create', $this->base(['tipoCobro' => 'MENSUAL']))
            ->assertStatus(400)->assertJsonFragment(['El tipo de cobro debe ser SECUENCIAL o ESPECIFICO.']);
        $this->postJson('/api/servicioscobro/create', $this->base(['obligatorio' => 'quizas']))->assertStatus(400);
        $this->postJson('/api/servicioscobro/create', $this->base(['descripcion' => str_repeat('A', 81)]))->assertStatus(400);
        $this->putJson('/api/servicioscobro', $this->base(['idServicio' => 99]))->assertStatus(404);
        $this->assertSame(2, DB::table('servicio')->count());
    }
}
