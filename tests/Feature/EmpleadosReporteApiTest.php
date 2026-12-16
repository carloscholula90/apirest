<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

// POST /empleados/generaReporte (PDF) y /empleados/imprimeXls (Excel) sobre SQLite en memoria
class EmpleadosReporteApiTest extends TestCase
{
    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'emp_rpt_test',
            'database.connections.emp_rpt_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        DB::purge('emp_rpt_test');

        // Los reportes se escriben en una carpeta temporal, no en storage/ del proyecto
        $this->storage = sys_get_temp_dir() . '/emp_rpt_' . uniqid();
        File::ensureDirectoryExists($this->storage . '/app/public');
        $this->app->useStoragePath($this->storage);
        config(['filesystems.disks.public.root' => $this->storage . '/app/public']);

        // Columnas reales (siaweb_pruebas) que usa el reporte
        Schema::create('persona', function (Blueprint $table) {
            $table->integer('uid')->primary();
            $table->string('curp', 20)->nullable();
            $table->string('nombre')->nullable();
            $table->string('primerApellido')->nullable();
            $table->string('segundoApellido')->nullable();
            $table->date('fechaNacimiento')->nullable();
            $table->integer('idEdoCivil')->nullable();
        });
        Schema::create('empleado', function (Blueprint $table) {
            $table->integer('uid');
            $table->integer('secuencia');
            $table->integer('idPuesto')->nullable();
            $table->dateTime('fechabaja')->nullable();
        });
        Schema::create('edoCivil', function (Blueprint $table) {
            $table->integer('idEdoCivil')->primary();
            $table->string('descripcion')->nullable();
        });
        Schema::create('puestos', function (Blueprint $table) {
            $table->integer('idPuesto')->primary();
            $table->string('descripcion')->nullable();
        });

        DB::table('edoCivil')->insert(['idEdoCivil' => 1, 'descripcion' => "SOLTERO\r"]);
        DB::table('puestos')->insert(['idPuesto' => 7, 'descripcion' => 'DOCENTE']);
        DB::table('persona')->insert([
            ['uid' => 10, 'curp' => 'AAAA000101HDFXXX01', 'nombre' => 'ANA', 'primerApellido' => 'PEREZ', 'segundoApellido' => null, 'fechaNacimiento' => '2000-01-31', 'idEdoCivil' => 1],
            ['uid' => 20, 'curp' => 'BBBB000101HDFXXX02', 'nombre' => 'LUIS', 'primerApellido' => 'GOMEZ', 'segundoApellido' => 'RUIZ', 'fechaNacimiento' => null, 'idEdoCivil' => null],
        ]);
        // 10: activo; 20: dado de baja
        DB::table('empleado')->insert([
            ['uid' => 10, 'secuencia' => 1, 'idPuesto' => 7, 'fechabaja' => null],
            ['uid' => 20, 'secuencia' => 1, 'idPuesto' => null, 'fechabaja' => '2025-08-20 00:16:29'],
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);
        parent::tearDown();
    }

    public function test_excel_trae_activo_y_fecha_de_baja_con_anchos(): void
    {
        $this->postJson('/api/empleados/imprimeXls')
            ->assertStatus(200)
            ->assertJsonPath('status', 200);

        $hoja = IOFactory::load($this->storage . '/app/public/empleados_rpt.xlsx')->getActiveSheet();

        $this->assertSame(
            ['UID', 'NOMBRE', 'CURP', 'FCH. NAC.', 'EDO. CIVIL', 'PUESTO', 'ACTIVO', 'FCH. BAJA'],
            $hoja->rangeToArray('A1:H1')[0]
        );
        // Nombre sin apellido faltante (CONCAT daba NULL), descripción sin \r, fechas dd/mm/aaaa
        $this->assertSame([10, 'ANA PEREZ', 'AAAA000101HDFXXX01', '31/01/2000', 'SOLTERO', 'DOCENTE', 'SÍ', null], $hoja->rangeToArray('A2:H2', null, true, false)[0]);
        $this->assertSame([20, 'LUIS GOMEZ RUIZ', 'BBBB000101HDFXXX02', null, null, null, 'NO', '20/08/2025'], $hoja->rangeToArray('A3:H3', null, true, false)[0]);
        $this->assertSame(3, $hoja->getHighestRow());

        // Anchos fijos: el nombre y el puesto, las columnas más anchas
        $this->assertSame(40.0, (float) $hoja->getColumnDimension('B')->getWidth());
        $this->assertSame(32.0, (float) $hoja->getColumnDimension('F')->getWidth());
        $this->assertSame(9.0, (float) $hoja->getColumnDimension('G')->getWidth());
        $this->assertTrue($hoja->getStyle('A1')->getFont()->getBold());
    }

    public function test_pdf_se_genera(): void
    {
        // pdfController abre un ob_start() que no cierra; se cierra aquí para que phpunit no marque la prueba
        $nivel = ob_get_level();
        $respuesta = $this->postJson('/api/empleados/generaReporte');
        while (ob_get_level() > $nivel)
            ob_end_clean();

        $respuesta->assertStatus(200)->assertJsonPath('status', 200);

        $pdf = $this->storage . '/app/public/empleados_rpt.pdf';
        $this->assertFileExists($pdf);
        $this->assertStringStartsWith('%PDF', file_get_contents($pdf, false, null, 0, 4));
    }

    public function test_sin_empleados_avisa(): void
    {
        DB::table('empleado')->delete();

        $this->postJson('/api/empleados/generaReporte')
            ->assertJsonPath('status', 500)
            ->assertJsonPath('message', 'No hay datos para generar el reporte');
    }

    public function test_anchos_pdf_caben_en_carta_horizontal(): void
    {
        $columnas = (new \ReflectionClassConstant(\App\Http\Controllers\Api\general\EmpleadoController::class, 'COLUMNAS_REPORTE'))->getValue();

        // 279.4 mm - 2 × 15 mm de margen = 249.4 mm ≈ 707 pt
        $this->assertLessThanOrEqual(707, array_sum(array_column($columnas, 1)));
        $this->assertSame(['ACTIVO', 'FCH. BAJA'], array_slice(array_column($columnas, 0), -2));
    }
}
