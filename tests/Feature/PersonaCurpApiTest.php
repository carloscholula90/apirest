<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

// GET /personas/curp/{curp}?tipo=alumno|empleado sobre SQLite en memoria
class PersonaCurpApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'curp_test',
            'database.connections.curp_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        DB::purge('curp_test');

        Schema::create('persona', function (Blueprint $table) {
            $table->integer('uid')->primary();
            $table->string('curp', 20)->nullable();
            $table->string('nombre')->nullable();
            $table->string('primerApellido')->nullable();
            $table->string('segundoApellido')->nullable();
            $table->date('fechaNacimiento')->nullable();
            $table->string('sexo', 2)->nullable();
            $table->string('rfc', 13)->nullable();
        });
        Schema::create('empleado', function (Blueprint $table) {
            $table->integer('uid');
            $table->integer('secuencia');
            $table->dateTime('fechabaja')->nullable();
        });
        Schema::create('alumno', function (Blueprint $table) {
            $table->integer('uid');
            $table->integer('secuencia');
            $table->tinyInteger('activo')->nullable();
        });

        DB::table('persona')->insert([
            ['uid' => 1, 'curp' => 'AAAA000101HDFXXX01', 'nombre' => 'ANA', 'primerApellido' => 'PEREZ', 'segundoApellido' => null, 'fechaNacimiento' => '2000-01-01', 'sexo' => 'M', 'rfc' => null],
            ['uid' => 2, 'curp' => 'BBBB000101HDFXXX02', 'nombre' => 'LUIS', 'primerApellido' => 'GOMEZ', 'segundoApellido' => 'RUIZ', 'fechaNacimiento' => '1990-05-05', 'sexo' => 'H', 'rfc' => 'GORL900505AAA'],
            ['uid' => 3, 'curp' => 'CCCC000101HDFXXX03', 'nombre' => 'EVA', 'primerApellido' => 'DIAZ', 'segundoApellido' => 'LUNA', 'fechaNacimiento' => '1985-03-03', 'sexo' => 'M', 'rfc' => null],
        ]);
        // 1: alumno activo y empleado; 2: empleado dado de baja, alumno inactivo; 3: nada
        DB::table('empleado')->insert([
            ['uid' => 1, 'secuencia' => 1, 'fechabaja' => null],
            ['uid' => 2, 'secuencia' => 1, 'fechabaja' => '2025-01-01 00:00:00'],
        ]);
        DB::table('alumno')->insert([
            ['uid' => 1, 'secuencia' => 1, 'activo' => 1],
            ['uid' => 2, 'secuencia' => 1, 'activo' => 0],
        ]);
    }

    public function test_empleado_vigente(): void
    {
        $this->getJson('/api/personas/curp/aaaa000101hdfxxx01?tipo=empleado')
            ->assertStatus(200)
            ->assertJsonPath('persona.uid', 1)
            ->assertJsonPath('persona.nombreCompleto', 'ANA PEREZ')
            ->assertJsonPath('persona.tipo', 'empleado')
            ->assertJsonPath('persona.esEmpleado', true)
            ->assertJsonMissingPath('persona.esAlumno');
    }

    public function test_alumno_activo(): void
    {
        $this->getJson('/api/personas/curp/AAAA000101HDFXXX01?tipo=alumno')
            ->assertStatus(200)
            ->assertJsonPath('persona.esAlumno', true)
            ->assertJsonMissingPath('persona.esEmpleado');
    }

    public function test_baja_e_inactivo_dan_false(): void
    {
        $this->getJson('/api/personas/curp/BBBB000101HDFXXX02?tipo=empleado')
            ->assertStatus(200)->assertJsonPath('persona.esEmpleado', false);
        $this->getJson('/api/personas/curp/BBBB000101HDFXXX02?tipo=alumno')
            ->assertStatus(200)->assertJsonPath('persona.esAlumno', false);
    }

    public function test_persona_sin_registros_da_false(): void
    {
        $this->getJson('/api/personas/curp/CCCC000101HDFXXX03?tipo=alumno')
            ->assertStatus(200)
            ->assertJsonPath('persona.nombreCompleto', 'EVA DIAZ LUNA')
            ->assertJsonPath('persona.esAlumno', false);
    }

    public function test_curp_inexistente_da_404(): void
    {
        $this->getJson('/api/personas/curp/ZZZZ000101HDFXXX99?tipo=alumno')->assertStatus(404);
    }

    public function test_validaciones(): void
    {
        $this->getJson('/api/personas/curp/AAAA000101HDFXXX01')
            ->assertStatus(400)->assertJsonPath('error.tipo.0', 'Indica el tipo a validar: alumno o empleado.');
        $this->getJson('/api/personas/curp/AAAA000101HDFXXX01?tipo=profesor')->assertStatus(400);
        $this->getJson('/api/personas/curp/CORTA?tipo=alumno')
            ->assertStatus(400)->assertJsonPath('error.curp.0', 'La CURP debe tener 18 caracteres alfanuméricos.');
    }
}
