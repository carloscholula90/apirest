<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

// Orden de cobro de servicios por nivel, en SQLite en memoria
class OrdenCobroServicioApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'ocs_test',
            'database.connections.ocs_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        DB::purge('ocs_test');

        Schema::create('nivel', function (Blueprint $table) {
            $table->integer('idNivel');
            $table->string('descripcion');
            $table->integer('activo');
        });
        Schema::create('servicio', function (Blueprint $table) {
            $table->integer('idServicio');
            $table->string('descripcion');
            $table->string('tipoCobro')->nullable();
        });
        Schema::create('ordenCobroServicio', function (Blueprint $table) {
            $table->integer('idNivel');
            $table->integer('idServicio');
            $table->integer('orden');
            $table->primary(['idNivel', 'idServicio']);
        });

        DB::table('nivel')->insert([
            ['idNivel' => 4, 'descripcion' => 'BACHILLERATO', 'activo' => 1],
            ['idNivel' => 5, 'descripcion' => "LICENCIATURA\r", 'activo' => 1],
        ]);
        DB::table('servicio')->insert([
            ['idServicio' => 1, 'descripcion' => 'INSCRIPCION', 'tipoCobro' => 'SECUENCIAL'],
            ['idServicio' => 2, 'descripcion' => 'COLEGIATURA', 'tipoCobro' => 'SECUENCIAL'],
            ['idServicio' => 3, 'descripcion' => 'RECARGO', 'tipoCobro' => 'SECUENCIAL'],
            ['idServicio' => 4, 'descripcion' => 'SALDO PERIODO ANTERIOR', 'tipoCobro' => 'SECUENCIAL'],
            ['idServicio' => 5, 'descripcion' => 'NOTA DE CARGO', 'tipoCobro' => 'ESPECIFICO'],
            ['idServicio' => 58, 'descripcion' => 'INCORPORACION COBAEP', 'tipoCobro' => 'SECUENCIAL'],
            ['idServicio' => 60, 'descripcion' => 'SIN TIPO', 'tipoCobro' => null],
        ]);
        DB::table('ordenCobroServicio')->insert([
            ['idNivel' => 5, 'idServicio' => 2, 'orden' => 4],
            ['idNivel' => 5, 'idServicio' => 4, 'orden' => 1],
            ['idNivel' => 5, 'idServicio' => 1, 'orden' => 2],
            ['idNivel' => 5, 'idServicio' => 3, 'orden' => 3],
            ['idNivel' => 4, 'idServicio' => 2, 'orden' => 1],
        ]);
    }

    public function test_lista_los_servicios_del_nivel_en_orden(): void
    {
        $lista = $this->getJson('/api/ordencobroservicio/5')->assertOk()->json('ordenCobro');

        $this->assertSame([4, 1, 3, 2], array_column($lista, 'idServicio'));
        $this->assertSame([1, 2, 3, 4], array_column($lista, 'orden'));
        $this->assertSame('SALDO PERIODO ANTERIOR', $lista[0]['descripcion']);
    }

    public function test_nivel_inexistente_da_404(): void
    {
        $this->getJson('/api/ordencobroservicio/99')->assertStatus(404);
        $this->putJson('/api/ordencobroservicio/99', ['servicios' => [1]])->assertStatus(404);
    }

    public function test_guarda_el_nuevo_orden_y_renumera(): void
    {
        $lista = $this->putJson('/api/ordencobroservicio/5', ['servicios' => [4, 3, 1, 2]])
            ->assertOk()->json('ordenCobro');

        $this->assertSame([4, 3, 1, 2], array_column($lista, 'idServicio'));
        $this->assertSame(2, DB::table('ordenCobroServicio')->where(['idNivel' => 5, 'idServicio' => 3])->value('orden'));
        // Otro nivel no se toca
        $this->assertSame(1, DB::table('ordenCobroServicio')->where('idNivel', 4)->count());
    }

    public function test_disponibles_solo_secuenciales_fuera_del_orden(): void
    {
        $lista = $this->getJson('/api/ordencobroservicio/5/disponibles')->assertOk()->json('servicios');
        $this->assertSame([58], array_column($lista, 'idServicio'));

        // Bachillerato solo tiene COLEGIATURA en el orden
        $lista = $this->getJson('/api/ordencobroservicio/4/disponibles')->assertOk()->json('servicios');
        $this->assertSame([58, 1, 3, 4], array_column($lista, 'idServicio'));

        $this->getJson('/api/ordencobroservicio/99/disponibles')->assertStatus(404);
    }

    public function test_agrega_un_servicio_secuencial_al_final(): void
    {
        $lista = $this->putJson('/api/ordencobroservicio/5', ['servicios' => [4, 1, 3, 2, 58]])
            ->assertOk()->json('ordenCobro');

        $this->assertSame([4, 1, 3, 2, 58], array_column($lista, 'idServicio'));
        $this->assertSame(5, $lista[4]['orden']);
    }

    public function test_quita_servicios_guardados_y_vacia_el_orden(): void
    {
        $lista = $this->putJson('/api/ordencobroservicio/5', ['servicios' => [4, 2]])->assertOk()->json('ordenCobro');
        $this->assertSame([4, 2], array_column($lista, 'idServicio'));
        // Los que se quitaron vuelven a estar disponibles
        $disponibles = $this->getJson('/api/ordencobroservicio/5/disponibles')->json('servicios');
        $this->assertSame([58, 1, 3], array_column($disponibles, 'idServicio'));

        $this->putJson('/api/ordencobroservicio/5', ['servicios' => []])->assertOk()->assertJson(['ordenCobro' => []]);
        $this->assertSame(0, DB::table('ordenCobroServicio')->where('idNivel', 5)->count());
        $this->assertSame(1, DB::table('ordenCobroServicio')->where('idNivel', 4)->count());
    }

    public function test_rechaza_servicios_que_no_son_secuenciales(): void
    {
        $this->putJson('/api/ordencobroservicio/5', ['servicios' => [4, 1, 3, 2, 5]])
            ->assertStatus(400)
            ->assertJsonFragment(['Solo se pueden agregar servicios de cobro SECUENCIAL. No lo son: NOTA DE CARGO.']);
        $this->putJson('/api/ordencobroservicio/5', ['servicios' => [4, 1, 3, 2, 60]])->assertStatus(400);

        $this->assertSame(4, DB::table('ordenCobroServicio')->where('idNivel', 5)->count());
    }

    public function test_rechaza_repetidos_vacios_e_inexistentes(): void
    {
        $this->putJson('/api/ordencobroservicio/5', [])->assertStatus(400);
        $this->putJson('/api/ordencobroservicio/5', ['servicios' => [1, 1]])->assertStatus(400);
        $this->putJson('/api/ordencobroservicio/5', ['servicios' => [1, 77]])
            ->assertStatus(400)->assertJsonFragment(['No existen los servicios: 77.']);
        // Nada cambió
        $this->assertSame(4, DB::table('ordenCobroServicio')->where('idNivel', 5)->count());
    }
}
