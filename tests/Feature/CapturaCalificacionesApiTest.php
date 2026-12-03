<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\FirmaWebAuthnDePrueba;
use Tests\TestCase;

// Captura de calificaciones del profesor, en SQLite en memoria con columnas reales
class CapturaCalificacionesApiTest extends TestCase
{
    use FirmaWebAuthnDePrueba;

    private const PROFE = 100;
    private const OTRO = 200;
    private const LLAVE = 'LlaveDePrueba_1234567890';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'calif_test',
            'database.connections.calif_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        DB::purge('calif_test');

        Schema::create('persona', function (Blueprint $t) {
            $t->unsignedInteger('uid')->primary();
            $t->string('nombre');
            $t->string('primerApellido')->nullable();
            $t->string('segundoApellido')->nullable();
        });
        Schema::create('empleado', function (Blueprint $t) {
            $t->unsignedInteger('uid');
            $t->integer('secuencia');
            $t->dateTime('fechabaja')->nullable();
        });
        Schema::create('nivel', function (Blueprint $t) { $t->integer('idNivel'); $t->string('descripcion'); });
        Schema::create('periodo', function (Blueprint $t) {
            $t->integer('idNivel'); $t->integer('idPeriodo'); $t->string('descripcion'); $t->integer('activo'); $t->integer('cerrado')->default(0);
        });
        Schema::create('asignatura', function (Blueprint $t) { $t->string('idAsignatura'); $t->string('descripcion'); });
        Schema::create('turno', function (Blueprint $t) { $t->integer('idTurno'); $t->string('descripcion'); $t->integer('parciales')->nullable(); });
        Schema::create('grupos', function (Blueprint $t) {
            $t->integer('grupoSec'); $t->integer('idNivel'); $t->integer('idPeriodo'); $t->string('idAsignatura');
            $t->string('grupo'); $t->unsignedInteger('uidProfesor')->nullable(); $t->integer('idTurno');
        });
        Schema::create('ciclos', function (Blueprint $t) { $t->integer('indexCiclo'); $t->unsignedInteger('uid'); $t->integer('secuencia'); });
        Schema::create('alumno', function (Blueprint $t) { $t->unsignedInteger('uid'); $t->integer('secuencia'); $t->unsignedInteger('matricula'); });
        Schema::create('calificaciones', function (Blueprint $t) {
            $t->integer('indexCiclo'); $t->integer('grupoSec'); $t->integer('secPlan');
            $t->float('Parcial1')->nullable(); $t->float('Parcial2')->nullable(); $t->float('Parcial3')->nullable();
            $t->float('CF')->nullable(); $t->integer('idExamen')->default(0); $t->dateTime('fechaModificacion')->nullable();
        });
        Schema::create('fechasCaptura', function (Blueprint $t) {
            $t->integer('idNivel'); $t->integer('idPeriodo'); $t->integer('parcial'); $t->date('fechaInicio'); $t->date('fechaFin');
        });
        (require base_path('database/migrations/2026_11_25_000001_create_llave_acceso_tables.php'))->up();
        (require base_path('database/migrations/2026_12_02_000001_add_fecha_uso_to_bitacora_firma.php'))->up();
        (require base_path('database/migrations/2026_12_02_000002_create_reto_firma_calificaciones_table.php'))->up();

        DB::table('persona')->insert([
            ['uid' => self::PROFE, 'nombre' => 'PROFE', 'primerApellido' => 'UNO', 'segundoApellido' => null],
            ['uid' => self::OTRO, 'nombre' => 'PROFE', 'primerApellido' => 'DOS', 'segundoApellido' => null],
            ['uid' => 1001, 'nombre' => 'ANA', 'primerApellido' => 'BRAVO', 'segundoApellido' => 'CRUZ'],
            ['uid' => 1002, 'nombre' => 'LUIS', 'primerApellido' => 'ALVAREZ', 'segundoApellido' => null],
            ['uid' => 1003, 'nombre' => 'EVA', 'primerApellido' => 'CASTRO', 'segundoApellido' => 'DIAZ'],
        ]);
        DB::table('empleado')->insert([['uid' => self::PROFE, 'secuencia' => 1, 'fechabaja' => null], ['uid' => self::OTRO, 'secuencia' => 1, 'fechabaja' => null]]);
        DB::table('nivel')->insert(['idNivel' => 5, 'descripcion' => "LICENCIATURA\r"]);
        DB::table('periodo')->insert(['idNivel' => 5, 'idPeriodo' => 112, 'descripcion' => 'OTOÑO 2026', 'activo' => 1, 'cerrado' => 0]);
        DB::table('asignatura')->insert([['idAsignatura' => 'ESN0506', 'descripcion' => 'ESTADISTICA'], ['idAsignatura' => 'DC-B1', 'descripcion' => 'ANTROPOLOGIA'], ['idAsignatura' => 'X1', 'descripcion' => 'AJENA']]);
        DB::table('turno')->insert([['idTurno' => 2, 'descripcion' => "VESPERTINO\r", 'parciales' => 3], ['idTurno' => 5, 'descripcion' => 'EJECUTIVO', 'parciales' => 0]]);
        DB::table('grupos')->insert([
            ['grupoSec' => 10, 'idNivel' => 5, 'idPeriodo' => 112, 'idAsignatura' => 'ESN0506', 'grupo' => '03V5A', 'uidProfesor' => self::PROFE, 'idTurno' => 2],
            ['grupoSec' => 20, 'idNivel' => 5, 'idPeriodo' => 112, 'idAsignatura' => 'DC-B1', 'grupo' => '14E1A', 'uidProfesor' => self::PROFE, 'idTurno' => 5],
            ['grupoSec' => 30, 'idNivel' => 5, 'idPeriodo' => 112, 'idAsignatura' => 'X1', 'grupo' => '01M1A', 'uidProfesor' => self::OTRO, 'idTurno' => 2],
        ]);
        DB::table('ciclos')->insert([['indexCiclo' => 1, 'uid' => 1001, 'secuencia' => 1], ['indexCiclo' => 2, 'uid' => 1002, 'secuencia' => 1], ['indexCiclo' => 3, 'uid' => 1003, 'secuencia' => 1]]);
        DB::table('alumno')->insert([['uid' => 1001, 'secuencia' => 1, 'matricula' => 2026001], ['uid' => 1002, 'secuencia' => 1, 'matricula' => 2026002], ['uid' => 1003, 'secuencia' => 1, 'matricula' => 2026003]]);
        DB::table('calificaciones')->insert([
            ['indexCiclo' => 1, 'grupoSec' => 10, 'secPlan' => 7, 'Parcial1' => 8, 'Parcial2' => 9, 'Parcial3' => null, 'CF' => null, 'idExamen' => 0],
            ['indexCiclo' => 2, 'grupoSec' => 10, 'secPlan' => 7, 'Parcial1' => 6, 'Parcial2' => null, 'Parcial3' => null, 'CF' => null, 'idExamen' => 0],
            ['indexCiclo' => 1, 'grupoSec' => 20, 'secPlan' => 8, 'Parcial1' => null, 'Parcial2' => null, 'Parcial3' => null, 'CF' => null, 'idExamen' => 0],
            ['indexCiclo' => 3, 'grupoSec' => 30, 'secPlan' => 9, 'Parcial1' => null, 'Parcial2' => null, 'Parcial3' => null, 'CF' => null, 'idExamen' => 0],
        ]);
        DB::table('fechasCaptura')->insert([
            ['idNivel' => 5, 'idPeriodo' => 112, 'parcial' => 1, 'fechaInicio' => '2026-09-21', 'fechaFin' => '2026-09-27'],
            ['idNivel' => 5, 'idPeriodo' => 112, 'parcial' => 2, 'fechaInicio' => '2026-10-26', 'fechaFin' => '2026-11-01'],
            ['idNivel' => 5, 'idPeriodo' => 112, 'parcial' => 3, 'fechaInicio' => '2026-11-23', 'fechaFin' => '2026-11-29'],
        ]);
        DB::table('llaveAccesoProfesor')->insert(['uid' => self::PROFE, 'credentialId' => self::LLAVE, 'llavePublica' => $this->crearLlaveDispositivo(), 'activo' => 1, 'contadorFirmas' => 0, 'fechaRegistro' => '2026-09-01 10:00:00']);

        $this->hoy('2026-10-28 12:00:00'); // parcial 2 abierto
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function hoy(string $fecha): void
    {
        Carbon::setTestNow(Carbon::parse($fecha, 'America/Mexico_City'));
    }

    private function firmar(int $grupoSec, int $parcial): string
    {
        $reto = $this->postJson('/api/llavesacceso/reto', ['uid' => self::PROFE, 'grupoSec' => $grupoSec, 'parcial' => $parcial])->assertOk()->json('reto.reto');
        return $this->postJson('/api/llavesacceso/validar', ['uid' => self::PROFE, 'credentialId' => self::LLAVE, 'grupoSec' => $grupoSec, 'parcial' => $parcial] + $this->firmaDispositivo($reto))
            ->assertOk()->json('firma.folio');
    }

    public function test_asignaturas_del_profesor_con_estatus_del_parcial_abierto(): void
    {
        $this->getJson('/api/capturacalificaciones/999/asignaturas')->assertStatus(403);

        $lista = collect($this->getJson('/api/capturacalificaciones/100/asignaturas')->assertOk()->json('asignaturas'))->keyBy('grupoSec');
        $this->assertSame([10, 20], $lista->keys()->sort()->values()->all());
        $this->assertSame('LICENCIATURA', $lista[10]['nivel']);
        $this->assertSame('VESPERTINO', $lista[10]['turno']);
        $this->assertSame(2, $lista[10]['parcialEnCaptura']);
        $this->assertSame('P2 INCOMPLETO 1/2', $lista[10]['estatus']['texto']);
        $this->assertTrue($lista[10]['estatus']['pendiente']);
        // EJECUTIVO captura su final en la ventana del parcial 1; hoy está abierto el 2
        $this->assertSame('SIN_CAPTURA_ABIERTA', $lista[20]['estatus']['clave']);
    }

    public function test_detalle_del_grupo_con_ventanas_y_alumnos(): void
    {
        $this->getJson('/api/capturacalificaciones/grupo/30?uid=100')->assertStatus(403);
        $this->getJson('/api/capturacalificaciones/grupo/999?uid=100')->assertStatus(404);

        $c = $this->getJson('/api/capturacalificaciones/grupo/10?uid=100')->assertOk()->json('captura');
        $this->assertSame(2, $c['grupo']['parcialEnCaptura']);
        $this->assertFalse($c['grupo']['finalHabilitada']);
        $this->assertSame(['CERRADO', 'ABIERTO', 'PROXIMO'], array_column($c['ventanas'], 'estado'));
        $this->assertSame(['ALVAREZ LUIS', 'BRAVO CRUZ ANA'], array_column($c['alumnos'], 'nombre'));
        $this->assertSame('2026002', $c['alumnos'][0]['matricula']);
    }

    public function test_guardar_exige_firma_valida_y_solo_el_parcial_abierto(): void
    {
        $datos = ['uid' => self::PROFE, 'calificaciones' => [['indexCiclo' => 2, 'secPlan' => 7, 'valor' => 8.25]]];

        $this->putJson('/api/capturacalificaciones/grupo/10', $datos)->assertStatus(400);
        $this->putJson('/api/capturacalificaciones/grupo/10', $datos + ['folio' => 'FC-INVENTADO'])->assertStatus(403);

        $folioOtroParcial = $this->firmar(10, 1);
        $this->putJson('/api/capturacalificaciones/grupo/10', $datos + ['folio' => $folioOtroParcial])->assertStatus(403);

        $folio = $this->firmar(10, 2);
        $r = $this->putJson('/api/capturacalificaciones/grupo/10', $datos + ['folio' => $folio])->assertOk()->json('guardado');
        $this->assertSame('Parcial2', $r['columna']);
        $this->assertEquals(8.3, DB::table('calificaciones')->where(['indexCiclo' => 2, 'grupoSec' => 10])->value('Parcial2'));
        $this->assertNull(DB::table('calificaciones')->where(['indexCiclo' => 2, 'grupoSec' => 10])->value('CF'));

        // Fuera de rango y renglones de otro grupo: se rechazan sin gastar el folio
        $folio = $this->firmar(10, 2);
        $this->putJson('/api/capturacalificaciones/grupo/10', ['uid' => self::PROFE, 'folio' => $folio, 'calificaciones' => [['indexCiclo' => 2, 'secPlan' => 7, 'valor' => 11]]])->assertStatus(400);
        $this->putJson('/api/capturacalificaciones/grupo/10', ['uid' => self::PROFE, 'folio' => $folio, 'calificaciones' => [['indexCiclo' => 3, 'secPlan' => 9, 'valor' => 7]]])->assertStatus(400);
        $this->assertNull(DB::table('bitacoraFirmaCalificaciones')->where('folio', $folio)->value('fechaUso'));

        // La firma vence a los 15 minutos
        $this->hoy('2026-10-28 12:20:00');
        $this->putJson('/api/capturacalificaciones/grupo/10', $datos + ['folio' => $folio])->assertStatus(403);
    }

    public function test_el_folio_ampara_un_solo_guardado(): void
    {
        $folio = $this->firmar(10, 2);

        // Un guardado con todas las notas del grupo usa el folio
        $this->putJson('/api/capturacalificaciones/grupo/10', ['uid' => self::PROFE, 'folio' => $folio, 'calificaciones' => [
            ['indexCiclo' => 1, 'secPlan' => 7, 'valor' => 9],
            ['indexCiclo' => 2, 'secPlan' => 7, 'valor' => 8],
        ]])->assertOk();
        $this->assertNotNull(DB::table('bitacoraFirmaCalificaciones')->where('folio', $folio)->value('fechaUso'));

        // Aunque sea para cambiar una sola nota, el mismo folio ya no sirve
        $this->putJson('/api/capturacalificaciones/grupo/10', ['uid' => self::PROFE, 'folio' => $folio, 'calificaciones' => [['indexCiclo' => 2, 'secPlan' => 7, 'valor' => 5]]])
            ->assertStatus(403)->assertJsonFragment(['message' => 'Esta firma ya se usó para guardar; vuelve a firmar con tu llave de acceso.']);
        $this->assertEquals(8.0, DB::table('calificaciones')->where(['indexCiclo' => 2, 'grupoSec' => 10])->value('Parcial2'));

        // Con una firma nueva sí guarda
        $this->putJson('/api/capturacalificaciones/grupo/10', ['uid' => self::PROFE, 'folio' => $this->firmar(10, 2), 'calificaciones' => [['indexCiclo' => 2, 'secPlan' => 7, 'valor' => 5]]])
            ->assertOk();
        $this->assertEquals(5.0, DB::table('calificaciones')->where(['indexCiclo' => 2, 'grupoSec' => 10])->value('Parcial2'));
    }

    public function test_en_el_ultimo_parcial_calcula_la_final(): void
    {
        $this->hoy('2026-11-25 10:00:00');
        $folio = $this->firmar(10, 3);
        $this->putJson('/api/capturacalificaciones/grupo/10', ['uid' => self::PROFE, 'folio' => $folio, 'calificaciones' => [
            ['indexCiclo' => 1, 'secPlan' => 7, 'valor' => 10],
            ['indexCiclo' => 2, 'secPlan' => 7, 'valor' => 7],
        ]])->assertOk()->assertJsonPath('guardado.finalesCalculadas', 1);

        $this->assertEquals(9.0, DB::table('calificaciones')->where(['indexCiclo' => 1, 'grupoSec' => 10])->value('CF'));
        // Al alumno 2 le falta el parcial 2: no tiene final
        $this->assertNull(DB::table('calificaciones')->where(['indexCiclo' => 2, 'grupoSec' => 10])->value('CF'));
    }

    public function test_sin_parciales_captura_la_final_en_la_ventana_del_parcial_1(): void
    {
        $this->putJson('/api/capturacalificaciones/grupo/20', ['uid' => self::PROFE, 'folio' => 'x', 'calificaciones' => [['indexCiclo' => 1, 'secPlan' => 8, 'valor' => 9]]])->assertStatus(409);

        $this->hoy('2026-09-23 09:00:00');
        $folio = $this->firmar(20, 0);
        $this->putJson('/api/capturacalificaciones/grupo/20', ['uid' => self::PROFE, 'folio' => $folio, 'calificaciones' => [['indexCiclo' => 1, 'secPlan' => 8, 'valor' => 9.5]]])
            ->assertOk()->assertJsonPath('guardado.columna', 'CF');
        $this->assertEquals(9.5, DB::table('calificaciones')->where(['indexCiclo' => 1, 'grupoSec' => 20])->value('CF'));
    }

    public function test_excel_protegido_de_ida_y_vuelta(): void
    {
        $respuesta = $this->get('/api/capturacalificaciones/grupo/10/excel?uid=100');
        $respuesta->assertOk();
        $this->assertStringContainsString('calificaciones_ESN0506_03V5A_P2.xlsx', $respuesta->headers->get('Content-Disposition'));

        $ruta = tempnam(sys_get_temp_dir(), 'cal') . '.xlsx';
        file_put_contents($ruta, $respuesta->streamedContent());
        $libro = IOFactory::load($ruta);
        $hoja = $libro->getSheetByName('Calificaciones');
        $this->assertTrue($hoja->getProtection()->getSheet());
        $this->assertSame('unprotected', $hoja->getStyle('D6')->getProtection()->getLocked());
        $this->assertNotSame('unprotected', $hoja->getStyle('C6')->getProtection()->getLocked());
        $this->assertSame('veryHidden', $libro->getSheetByName('control')->getSheetState());
        $this->assertSame('1002', (string) $hoja->getCell('A6')->getValue());

        // El profesor llena la columna D; se agrega un ID ajeno y un valor fuera de rango
        $hoja->setCellValue('D6', 7.5);
        $hoja->setCellValue('D7', 12);
        $hoja->setCellValue('A8', '9999');
        $hoja->setCellValue('D8', 8);
        IOFactory::createWriter($libro, 'Xlsx')->save($ruta);

        $lectura = $this->post('/api/capturacalificaciones/grupo/10/excel', [
            'uid' => self::PROFE,
            'archivo' => new UploadedFile($ruta, 'calificaciones_ESN0506_03V5A_P2.xlsx', null, null, true),
        ], ['Accept' => 'application/json'])->assertOk()->json('lectura');

        $this->assertSame([['indexCiclo' => 2, 'secPlan' => 7, 'uid' => 1002, 'valor' => 7.5]], $lectura['aplicar']);
        $this->assertCount(2, $lectura['errores']);
        $this->assertSame(0, DB::table('calificaciones')->where(['indexCiclo' => 2, 'grupoSec' => 10])->whereNotNull('Parcial2')->count());
        @unlink($ruta);

        // Otro parcial: el archivo ya no corresponde
        $this->hoy('2026-11-25 10:00:00');
        file_put_contents($ruta, $respuesta->streamedContent());
        $this->post('/api/capturacalificaciones/grupo/10/excel', ['uid' => self::PROFE, 'archivo' => new UploadedFile($ruta, 'a.xlsx', null, null, true)], ['Accept' => 'application/json'])
            ->assertStatus(400)->assertJsonFragment(['El archivo es de otro parcial; descarga el del parcial abierto.']);
        @unlink($ruta);
    }
}
