<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Catálogo de logotipos sobre SQLite en memoria y un disco falso para las imágenes
class LogotiposApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'logotipos_test',
            'database.connections.logotipos_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        DB::purge('logotipos_test');
        Storage::fake('local');

        Schema::create('logotipos', function (Blueprint $table) {
            $table->increments('idLogotipo');
            $table->string('descripcion', 100);
            $table->string('archivo', 60)->unique();
            $table->tinyInteger('activo')->default(1);
            $table->dateTime('fechaAlta')->nullable();
            $table->dateTime('fechaModificacion')->nullable();
        });
        Schema::create('grupos', function (Blueprint $table) {
            $table->integer('gruposec')->primary();
            $table->string('logoSep', 60)->nullable();
        });

        DB::table('logotipos')->insert([
            ['descripcion' => 'LOGOTIPO SEP 01', 'archivo' => 'logo-sep-ajustado-01.png', 'activo' => 1],
            ['descripcion' => 'LOGOTIPO SEP 02', 'archivo' => 'logo-sep-ajustado-02.png', 'activo' => 0],
        ]);
        DB::table('grupos')->insert([
            ['gruposec' => 1, 'logoSep' => 'logo-sep-ajustado-01.png'],
            ['gruposec' => 2, 'logoSep' => 'logo-sep-ajustado-01.png'],
            ['gruposec' => 3, 'logoSep' => null],
        ]);
    }

    private function png($nombre = 'logo.png')
    {
        return UploadedFile::fake()->image($nombre, 300, 120);
    }

    public function test_lista_con_grupos_que_lo_usan_y_filtro_de_activos(): void
    {
        $r = $this->getJson('/api/logotipos')->assertOk()->json('logotipos');
        $this->assertCount(2, $r);
        $this->assertSame(2, $r[0]['grupos']);
        $this->assertFalse($r[0]['tieneImagen']);

        $activos = $this->getJson('/api/logotipos?activo=1')->assertOk()->json('logotipos');
        $this->assertCount(1, $activos);
        $this->assertSame('logo-sep-ajustado-01.png', $activos[0]['archivo']);
    }

    public function test_lista_vacia_es_200(): void
    {
        DB::table('logotipos')->delete();
        $this->getJson('/api/logotipos')->assertOk()->assertJson(['logotipos' => []]);
    }

    public function test_alta_guarda_imagen_y_normaliza(): void
    {
        $r = $this->post('/api/logotipos/create', ['descripcion' => '  logo nuevo ', 'imagen' => $this->png()], ['Accept' => 'application/json'])
            ->assertOk()->json('logotipo');

        $this->assertSame('LOGO NUEVO', $r['descripcion']);
        $this->assertSame(1, $r['activo']);
        $this->assertTrue($r['tieneImagen']);
        $this->assertLessThanOrEqual(60, strlen($r['archivo']));
        Storage::disk('local')->assertExists('logotipos/' . $r['archivo']);

        $this->get('/api/logotipos/imagen/' . $r['archivo'])->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_alta_valida_imagen_y_duplicados(): void
    {
        $h = ['Accept' => 'application/json'];
        $this->post('/api/logotipos/create', ['descripcion' => 'SIN IMAGEN'], $h)->assertStatus(400);
        $this->post('/api/logotipos/create', [
            'descripcion' => 'TEXTO',
            'imagen' => UploadedFile::fake()->create('logo.svg', 4, 'image/svg+xml'),
        ], $h)->assertStatus(400);
        $this->post('/api/logotipos/create', ['descripcion' => 'logotipo sep 01', 'imagen' => $this->png()], $h)
            ->assertStatus(400)->assertJsonPath('error.descripcion.0', 'Ya existe un logotipo con el nombre LOGOTIPO SEP 01.');
        $this->assertSame(2, DB::table('logotipos')->count());
    }

    public function test_editar_solo_cambia_lo_que_llega(): void
    {
        $this->putJson('/api/logotipos/1', ['activo' => 0])->assertOk()->assertJsonPath('logotipo.descripcion', 'LOGOTIPO SEP 01');
        $this->assertSame(0, (int) DB::table('logotipos')->where('idLogotipo', 1)->value('activo'));

        $this->putJson('/api/logotipos/1', ['descripcion' => 'sep principal'])->assertOk()->assertJsonPath('logotipo.activo', 0);
        $this->putJson('/api/logotipos/1', ['descripcion' => 'LOGOTIPO SEP 02'])->assertStatus(400);
        // Editarse a sí mismo con el mismo nombre no es duplicado
        $this->putJson('/api/logotipos/1', ['descripcion' => 'SEP PRINCIPAL'])->assertOk();
        $this->putJson('/api/logotipos/99', ['activo' => 1])->assertNotFound();
    }

    public function test_cambiar_imagen_conserva_el_nombre_del_archivo(): void
    {
        $r = $this->post('/api/logotipos/1/imagen', ['imagen' => UploadedFile::fake()->image('otro.jpg', 200, 80)], ['Accept' => 'application/json'])
            ->assertOk()->json('logotipo');

        $this->assertSame('logo-sep-ajustado-01.png', $r['archivo']);
        $this->assertTrue($r['tieneImagen']);
        // El tipo sale del contenido aunque el nombre diga .png
        $this->get('/api/logotipos/imagen/logo-sep-ajustado-01.png')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_imagen_solo_del_catalogo(): void
    {
        $this->get('/api/logotipos/imagen/logo-sep-ajustado-02.png')->assertNotFound();
        $this->get('/api/logotipos/imagen/no-existe.png')->assertNotFound();
        $this->get('/api/logotipos/imagen/..%2F..%2F.env')->assertNotFound();
    }

    public function test_eliminar_bloquea_si_un_grupo_lo_usa(): void
    {
        $this->deleteJson('/api/logotipos/1')->assertStatus(400)
            ->assertJsonPath('message', 'No se puede eliminar: 2 grupos lo usan en el acta. Desactívalo para que ya no se pueda elegir.');

        Storage::disk('local')->put('logotipos/logo-sep-ajustado-02.png', 'x');
        $this->deleteJson('/api/logotipos/2')->assertOk();
        $this->assertFalse(DB::table('logotipos')->where('idLogotipo', 2)->exists());
        Storage::disk('local')->assertMissing('logotipos/logo-sep-ajustado-02.png');
        $this->deleteJson('/api/logotipos/2')->assertNotFound();
    }
}
