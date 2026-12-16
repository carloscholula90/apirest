<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\escolar\DocumentosController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

// Pase de lista y acta de examen en lote (imprimedocumentos), sobre SQLite en memoria
// con las columnas reales que usa la consulta de alumnos
class ImprimeDocumentosApiTest extends TestCase
{
    private $generados = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'docs_test',
            'database.connections.docs_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'siaweb.reportes_url' => 'http://reportes.test/',
        ]);
        DB::purge('docs_test');

        // Función de MySQL que usa la consulta
        DB::connection()->getPdo()->sqliteCreateFunction('CONLETRA', function ($c) {
            $l = ['CERO', 'UNO', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE', 'DIEZ'];
            return $c === null ? 'FUERA DE RANGO' : $l[(int) $c];
        }, 1);

        Schema::create('grupos', function (Blueprint $t) {
            $t->integer('grupoSec')->primary();
            $t->integer('idNivel'); $t->integer('idPeriodo'); $t->string('idAsignatura'); $t->string('grupo');
            $t->integer('uidProfesor')->nullable(); $t->integer('inscritos')->nullable();
            $t->integer('uidSecretario')->nullable(); $t->integer('uidPresidente')->nullable(); $t->integer('uidSupervisor')->nullable();
            $t->date('fechaIni')->nullable(); $t->string('horaIni')->nullable(); $t->string('horaFin')->nullable();
            $t->integer('idTurno')->nullable(); $t->string('logoSep')->nullable();
        });
        Schema::create('asignatura', function (Blueprint $t) { $t->string('idAsignatura'); $t->string('descripcion'); });
        Schema::create('periodo', function (Blueprint $t) { $t->integer('idNivel'); $t->integer('idPeriodo'); $t->string('descripcion'); });
        Schema::create('ciclos', function (Blueprint $t) {
            $t->integer('indexCiclo'); $t->integer('idNivel'); $t->integer('idPeriodo'); $t->integer('uid');
            $t->integer('secuencia'); $t->string('grupo'); $t->integer('inscrito')->nullable();
        });
        Schema::create('calificaciones', function (Blueprint $t) {
            $t->integer('indexCiclo'); $t->integer('grupoSec');
            $t->decimal('Parcial1')->nullable(); $t->decimal('Parcial2')->nullable(); $t->decimal('Parcial3')->nullable();
            $t->decimal('CF')->nullable(); $t->integer('idExamen')->nullable();
        });
        Schema::create('tipoExamen', function (Blueprint $t) { $t->integer('idExamen'); $t->string('descripcion'); });
        Schema::create('alumno', function (Blueprint $t) {
            $t->integer('uid'); $t->integer('secuencia'); $t->string('matricula')->nullable();
            $t->integer('idPlan'); $t->integer('idNivel'); $t->integer('idCarrera');
        });
        Schema::create('plan', function (Blueprint $t) {
            $t->integer('idPlan'); $t->integer('idNivel'); $t->integer('idCarrera');
            $t->integer('idModalidad')->nullable(); $t->string('rvoe')->nullable();
        });
        Schema::create('detasignatura', function (Blueprint $t) {
            $t->integer('idNivel'); $t->integer('idCarrera'); $t->integer('idPlan'); $t->string('idAsignatura'); $t->integer('condocente')->nullable();
        });
        Schema::create('persona', function (Blueprint $t) {
            $t->integer('uid'); $t->string('nombre'); $t->string('primerApellido')->nullable(); $t->string('segundoApellido')->nullable();
        });
        Schema::create('nivel', function (Blueprint $t) { $t->integer('idNivel'); });
        Schema::create('carrera', function (Blueprint $t) { $t->integer('idNivel'); $t->integer('idCarrera'); $t->string('descripcion'); });
        Schema::create('turno', function (Blueprint $t) { $t->integer('idTurno'); $t->string('descripcion'); });
        Schema::create('modalidad', function (Blueprint $t) { $t->integer('idModalidad'); $t->string('descripcion'); });
        Schema::create('configuracionActas', function (Blueprint $t) {
            $t->integer('idNivel'); $t->integer('idSecretario')->nullable(); $t->integer('idPresidente')->nullable(); $t->integer('idSupervisor')->nullable();
        });

        DB::table('nivel')->insert(['idNivel' => 5]);
        DB::table('carrera')->insert(['idNivel' => 5, 'idCarrera' => 4, 'descripcion' => 'DISEÑO GRÁFICO']);
        DB::table('plan')->insert(['idPlan' => 1, 'idNivel' => 5, 'idCarrera' => 4, 'idModalidad' => 1, 'rvoe' => 'RVOE-1']);
        DB::table('modalidad')->insert(['idModalidad' => 1, 'descripcion' => 'ESCOLARIZADA']);
        DB::table('periodo')->insert(['idNivel' => 5, 'idPeriodo' => 112, 'descripcion' => 'OTOÑO 2026']);
        DB::table('turno')->insert([['idTurno' => 1, 'descripcion' => "MATUTINO\r"], ['idTurno' => 3, 'descripcion' => 'VESPERTINO']]);
        DB::table('tipoExamen')->insert(['idExamen' => 0, 'descripcion' => 'ORDINARIO']);
        DB::table('asignatura')->insert([['idAsignatura' => 'DG101', 'descripcion' => 'DIBUJO'], ['idAsignatura' => 'DG102', 'descripcion' => 'COLOR']]);
        DB::table('persona')->insert([
            ['uid' => 1, 'nombre' => 'ANA', 'primerApellido' => 'ALFA', 'segundoApellido' => null],
            ['uid' => 2, 'nombre' => 'BETO', 'primerApellido' => 'BETA', 'segundoApellido' => 'B'],
            ['uid' => 3, 'nombre' => 'CARLA', 'primerApellido' => 'GAMA', 'segundoApellido' => 'G'],
            ['uid' => 90, 'nombre' => 'PEDRO', 'primerApellido' => 'PROFE', 'segundoApellido' => 'P'],
            ['uid' => 91, 'nombre' => 'SARA', 'primerApellido' => 'SECRE', 'segundoApellido' => 'S'],
            ['uid' => 92, 'nombre' => 'VICTOR', 'primerApellido' => 'SUPER', 'segundoApellido' => 'V'],
            ['uid' => 93, 'nombre' => 'OMAR', 'primerApellido' => 'OTRO', 'segundoApellido' => 'O'],
        ]);
        DB::table('configuracionActas')->insert(['idNivel' => 5, 'idSecretario' => 91, 'idPresidente' => 93, 'idSupervisor' => 92]);

        // 04M1A (matutino, 1er semestre) con dos asignaturas; 04V3A (vespertino, 3er semestre) con una
        DB::table('grupos')->insert([
            ['grupoSec' => 10, 'idNivel' => 5, 'idPeriodo' => 112, 'idAsignatura' => 'DG101', 'grupo' => '04M1A', 'uidProfesor' => 90, 'inscritos' => 2,
             'uidSecretario' => null, 'uidPresidente' => null, 'uidSupervisor' => 93, 'fechaIni' => '2026-12-15', 'horaIni' => '10:00:00', 'horaFin' => '12:00:00', 'idTurno' => 1, 'logoSep' => null],
            ['grupoSec' => 11, 'idNivel' => 5, 'idPeriodo' => 112, 'idAsignatura' => 'DG102', 'grupo' => '04M1A', 'uidProfesor' => 90, 'inscritos' => 2,
             'uidSecretario' => null, 'uidPresidente' => null, 'uidSupervisor' => null, 'fechaIni' => null, 'horaIni' => null, 'horaFin' => null, 'idTurno' => 1, 'logoSep' => null],
            ['grupoSec' => 12, 'idNivel' => 5, 'idPeriodo' => 112, 'idAsignatura' => 'DG101', 'grupo' => '04V3A', 'uidProfesor' => 90, 'inscritos' => 1,
             'uidSecretario' => null, 'uidPresidente' => null, 'uidSupervisor' => null, 'fechaIni' => null, 'horaIni' => null, 'horaFin' => null, 'idTurno' => 3, 'logoSep' => null],
        ]);
        DB::table('alumno')->insert([
            ['uid' => 1, 'secuencia' => 1, 'matricula' => 'A1', 'idPlan' => 1, 'idNivel' => 5, 'idCarrera' => 4],
            ['uid' => 2, 'secuencia' => 1, 'matricula' => 'A2', 'idPlan' => 1, 'idNivel' => 5, 'idCarrera' => 4],
            ['uid' => 3, 'secuencia' => 1, 'matricula' => 'A3', 'idPlan' => 1, 'idNivel' => 5, 'idCarrera' => 4],
        ]);
        DB::table('ciclos')->insert([
            ['indexCiclo' => 100, 'idNivel' => 5, 'idPeriodo' => 112, 'uid' => 1, 'secuencia' => 1, 'grupo' => '04M1A', 'inscrito' => 1],
            ['indexCiclo' => 101, 'idNivel' => 5, 'idPeriodo' => 112, 'uid' => 2, 'secuencia' => 1, 'grupo' => '04M1A', 'inscrito' => null],
            ['indexCiclo' => 102, 'idNivel' => 5, 'idPeriodo' => 112, 'uid' => 3, 'secuencia' => 1, 'grupo' => '04V3A', 'inscrito' => 1],
        ]);
        DB::table('calificaciones')->insert([
            ['indexCiclo' => 100, 'grupoSec' => 10, 'CF' => 9, 'idExamen' => 0],
            ['indexCiclo' => 101, 'grupoSec' => 10, 'CF' => 5, 'idExamen' => 0],
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->generados as $archivo) {
            @unlink(storage_path('app/public/'.basename($archivo)));
        }
        parent::tearDown();
    }

    private function imprime($doc, array $datos)
    {
        $res = $this->postJson('/api/imprimedocumentos/'.$doc, $datos);
        if ($res->status() === 200) {
            $this->generados[] = $res->json('message');
        }
        return $res;
    }

    public function test_filtra_por_turno_y_semestre_y_ordena_por_grupo()
    {
        $c = new DocumentosController();

        $todos = $c->obtenerDatosAlumnos(5, 4, 112);
        $this->assertSame(['04M1A|DG101', '04M1A|DG101', '04M1A|DG102', '04M1A|DG102', '04V3A|DG101'],
            array_map(function ($r) { return $r->grupo.'|'.$r->idAsignatura; }, $todos));

        $this->assertCount(1, $c->obtenerDatosAlumnos(5, 4, 112, null, null, 3));
        $this->assertCount(4, $c->obtenerDatosAlumnos(5, 4, 112, null, null, null, 1));
        $this->assertCount(0, $c->obtenerDatosAlumnos(5, 4, 112, null, null, 1, 3));
    }

    public function test_pase_de_lista_en_lote_y_compatible_con_grupo_y_asignatura()
    {
        $this->imprime('paseslista', ['nivel' => 5, 'periodo' => 112, 'carrera' => 4, 'turno' => 1])
            ->assertStatus(200)->assertJsonPath('status', 200);
        $this->assertStringStartsWith('http://reportes.test/paseLista_', end($this->generados));
        $this->assertFileExists(storage_path('app/public/'.basename(end($this->generados))));

        // Como lo llamaban antes: con texto en lugar de números y grupo + asignatura
        $this->imprime('paseslista', ['nivel' => '5', 'periodo' => '112', 'carrera' => '4', 'turno' => '1', 'grupo' => '04M1A', 'asignatura' => 'DG101'])
            ->assertStatus(200);
    }

    public function test_acta_en_lote()
    {
        $this->imprime('actas', ['nivel' => 5, 'periodo' => 112, 'carrera' => 4, 'turno' => 1])
            ->assertStatus(200)->assertJsonPath('status', 200);
        $this->assertStringStartsWith('http://reportes.test/actaDeExamen_', end($this->generados));
    }

    public function test_acta_llena_fecha_calificaciones_y_firmantes()
    {
        $c = new DocumentosController();
        $alumnos = $c->obtenerDatosAlumnos(5, 4, 112, 'DG101', '04M1A');

        $nombres = (new \ReflectionMethod($c, 'nombresFirmantes'));
        $nombres->setAccessible(true);
        $html = (new \ReflectionMethod($c, 'htmlActa'));
        $html->setAccessible(true);
        $partes = $html->invoke($c, $alumnos, $nombres->invoke($c, $alumnos));
        $texto = implode("", $partes);

        // 2 alumnos: los otros 25 renglones del formato van aparte, sin número, para cancelarlos con la diagonal
        $this->assertSame(25, substr_count($partes["vacios"], "<tr>"));
        $this->assertSame(2, substr_count($partes["tabla"], "<tr><td>"));

        $this->assertStringContainsString('El día 15 de DICIEMBRE de 2026 a las 10:00 horas', $texto);
        $this->assertStringContainsString('terminó a las 12:00 horas', $texto);
        $this->assertStringContainsString('FECHA: 15/12/2026', $texto);
        $this->assertStringContainsString('CICLO ESCOLAR: OTOÑO 2026', $texto);
        $this->assertStringContainsString('MODALIDAD EDUCATIVA: ESCOLARIZADA', $texto);
        $this->assertStringContainsString('RVOE: RVOE-1', $texto);
        $this->assertStringContainsString('SEMESTRE: 1', $texto);
        $this->assertStringContainsString('GRUPO: 04M1A', $texto);
        $this->assertStringContainsString('1 alumnos aprobados y 1 no aprobados', $texto);
        // Solo los firmantes guardados en el grupo: el supervisor (93) sí; secretario y presidente no están
        // guardados y quedan en blanco, aunque la configuración del nivel y el profesor los tendrían por omisión
        $this->assertStringContainsString('_______________________________<br><br>SECRETARIO', $texto);
        $this->assertStringContainsString('_______________________________<br><br>PRESIDENTE', $texto);
        $this->assertStringContainsString('OMAR OTRO O<br>VOCAL', $texto);
        $this->assertStringNotContainsString('SARA SECRE', $texto);
        $this->assertStringNotContainsString('PEDRO PROFE P<br>', $texto);
    }

    public function test_rvoe_del_plan_con_mas_alumnos_cuando_el_grupo_mezcla_planes()
    {
        // Plan 2 de la misma carrera; el primer alumno de la lista (ALFA) pasa al plan 2 y entra uno más al plan 1
        DB::table('plan')->insert(['idPlan' => 2, 'idNivel' => 5, 'idCarrera' => 4, 'idModalidad' => 1, 'rvoe' => 'RVOE-2']);
        DB::table('alumno')->where('uid', 1)->update(['idPlan' => 2]);
        DB::table('persona')->insert(['uid' => 4, 'nombre' => 'DORA', 'primerApellido' => 'DELTA', 'segundoApellido' => 'D']);
        DB::table('alumno')->insert(['uid' => 4, 'secuencia' => 1, 'matricula' => 'A4', 'idPlan' => 1, 'idNivel' => 5, 'idCarrera' => 4]);
        DB::table('ciclos')->insert(['indexCiclo' => 103, 'idNivel' => 5, 'idPeriodo' => 112, 'uid' => 4, 'secuencia' => 1, 'grupo' => '04M1A', 'inscrito' => 1]);

        $c = new DocumentosController();
        $alumnos = $c->obtenerDatosAlumnos(5, 4, 112, 'DG101', '04M1A');
        $this->assertSame('RVOE-2', $alumnos[0]->rvoe);

        $html = new \ReflectionMethod($c, 'htmlActa');
        $html->setAccessible(true);
        $texto = implode("", $html->invoke($c, $alumnos, []));

        $this->assertStringContainsString('RVOE: RVOE-1', $texto);
    }

    public function test_usa_el_logotipo_del_grupo_solo_si_es_del_catalogo_y_tiene_imagen()
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        Schema::create('logotipos', function (Blueprint $t) { $t->increments('idLogotipo'); $t->string('archivo'); $t->tinyInteger('activo')->default(1); });
        DB::table('logotipos')->insert([['archivo' => 'logo-sep-01.png'], ['archivo' => 'logo-sin-imagen.png']]);
        \Illuminate\Support\Facades\Storage::disk('local')->put('logotipos/logo-sep-01.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
        \Illuminate\Support\Facades\Storage::disk('local')->put('logotipos/fuera-del-catalogo.png', 'x');

        // Carpeta /secciones/img/logos del sitio: solo tiene logo-del-sitio.png
        config(['siaweb.logos_url' => 'https://sitio.test/secciones/img/logos/']);
        \Illuminate\Support\Facades\Http::fake([
            'sitio.test/secciones/img/logos/logo-del-sitio.png' => \Illuminate\Support\Facades\Http::response('PNG-DEL-SITIO', 200, ['Content-Type' => 'image/png']),
            '*' => \Illuminate\Support\Facades\Http::response('<html>no existe</html>', 404, ['Content-Type' => 'text/html']),
        ]);

        $c = new DocumentosController();
        $logo = new \ReflectionMethod($c, 'logoSep');
        $logo->setAccessible(true);

        // 1) Imagen subida al catálogo de la API
        $this->assertSame(\Illuminate\Support\Facades\Storage::disk('local')->path('logotipos/logo-sep-01.png'), $logo->invoke($c, 'logo-sep-01.png'));
        // 2) Sin imagen en la API: se toma la del sitio
        $this->assertSame('@PNG-DEL-SITIO', $logo->invoke($c, 'logo-del-sitio.png'));
        // 3) No está en ninguno de los dos
        $this->assertNull($logo->invoke($c, 'logo-sin-imagen.png'));
        // Un archivo de storage que no es del catálogo no se usa
        $this->assertNull($logo->invoke($c, 'fuera-del-catalogo.png'));
        // Nunca rutas ni URLs
        $this->assertNull($logo->invoke($c, '../logotipos/logo-sep-01.png'));
        $this->assertNull($logo->invoke($c, 'https://otro.test/x.png'));
        $this->assertNull($logo->invoke($c, null));
        \Illuminate\Support\Facades\Http::assertNotSent(function ($r) { return strpos($r->url(), 'otro.test') !== false; });

        // Con logotipo asignado los dos documentos se generan
        DB::table('grupos')->update(['logoSep' => 'logo-sep-01.png']);
        $this->imprime('actas', ['nivel' => 5, 'periodo' => 112, 'carrera' => 4, 'turno' => 1])->assertStatus(200);
        $this->imprime('paseslista', ['nivel' => 5, 'periodo' => 112, 'carrera' => 4, 'turno' => 1])->assertStatus(200);
    }

    public function test_marca_de_agua_solo_si_al_acta_le_faltan_datos()
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response('', 404)]);
        Schema::create('logotipos', function (Blueprint $t) { $t->increments('idLogotipo'); $t->string('archivo'); $t->tinyInteger('activo')->default(1); });
        DB::table('logotipos')->insert(['archivo' => 'logo-sep-01.png']);
        \Illuminate\Support\Facades\Storage::disk('local')->put('logotipos/logo-sep-01.png', 'png');

        $c = new DocumentosController();
        $faltantes = new \ReflectionMethod($c, 'faltantesActa');
        $faltantes->setAccessible(true);

        // DG101 de 04M1A: tiene profesor, supervisor, fecha y horas; le faltan secretario, presidente y logotipo
        // (los predeterminados del nivel y el profesor no cuentan ni se imprimen)
        $grupo = $c->obtenerDatosAlumnos(5, 4, 112, 'DG101', '04M1A')[0];
        $this->assertSame(['secretario', 'presidente', 'logotipo'], $faltantes->invoke($c, $grupo));

        DB::table('grupos')->where('grupoSec', 10)->update(['uidSecretario' => 91, 'uidPresidente' => 90, 'logoSep' => 'logo-sep-01.png']);
        $grupo = (new DocumentosController())->obtenerDatosAlumnos(5, 4, 112, 'DG101', '04M1A')[0];
        $this->assertSame([], $faltantes->invoke(new DocumentosController(), $grupo));

        // DG102 no tiene nada capturado salvo el profesor
        $grupo = $c->obtenerDatosAlumnos(5, 4, 112, 'DG102', '04M1A')[0];
        $this->assertSame(['secretario', 'presidente', 'supervisor', 'fecha', 'hora de inicio', 'hora de término', 'logotipo'], $faltantes->invoke($c, $grupo));

        $this->imprime('actas', ['nivel' => 5, 'periodo' => 112, 'carrera' => 4, 'turno' => 1])->assertStatus(200);
    }

    public function test_valida_filtros_y_responde_404_sin_alumnos()
    {
        $this->postJson('/api/imprimedocumentos/actas', ['nivel' => 5])
            ->assertStatus(400)->assertJsonStructure(['error' => ['periodo', 'carrera', 'turno']]);

        // El turno es obligatorio en los dos documentos
        $this->postJson('/api/imprimedocumentos/paseslista', ['nivel' => 5, 'periodo' => 112, 'carrera' => 4])
            ->assertStatus(400)->assertJsonStructure(['error' => ['turno']]);

        $this->postJson('/api/imprimedocumentos/paseslista', ['nivel' => 5, 'periodo' => 112, 'carrera' => 4, 'turno' => 1, 'grupo' => 'ZZZZ'])
            ->assertStatus(404)->assertJsonPath('message', 'No hay alumnos inscritos con los filtros seleccionados');
    }
}
