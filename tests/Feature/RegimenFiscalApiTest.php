<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

// Catálogo regimenFiscal para el select de empleados, en SQLite en memoria
class RegimenFiscalApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'regimen_test',
            'database.connections.regimen_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        DB::purge('regimen_test');

        Schema::create('regimenFiscal', function (Blueprint $table) {
            $table->integer('idRegimenFiscal');
            $table->string('descripcion');
            $table->integer('activo');
            $table->dateTime('fechaCreacion')->nullable();
        });

        DB::table('regimenFiscal')->insert([
            ['idRegimenFiscal' => 1, 'descripcion' => 'RESICO', 'activo' => 1],
            ['idRegimenFiscal' => 2, 'descripcion' => "HONORARIOS\r", 'activo' => 1],
            ['idRegimenFiscal' => 3, 'descripcion' => 'ASIMILADOS', 'activo' => 0],
        ]);
    }

    public function test_lista_todos_ordenados_por_descripcion(): void
    {
        $lista = $this->getJson('/api/regimenfiscal')->assertOk()->json('regimenesFiscales');

        $this->assertSame(['ASIMILADOS', 'HONORARIOS', 'RESICO'], array_column($lista, 'descripcion'));
        $this->assertSame(0, $lista[0]['activo']);
    }

    public function test_activos_omite_los_inactivos(): void
    {
        $lista = $this->getJson('/api/regimenfiscal/activos')->assertOk()->json('regimenesFiscales');

        $this->assertSame([2, 1], array_column($lista, 'idRegimenFiscal'));
    }
}
