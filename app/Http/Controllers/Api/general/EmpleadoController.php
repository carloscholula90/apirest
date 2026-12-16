<?php

namespace App\Http\Controllers\Api\general;  
use App\Http\Controllers\Controller;
use App\Models\general\Contacto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
use App\Http\Controllers\Api\serviciosGenerales\pdfController;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Log;     
use App\Models\general\Persona;    
use App\Models\general\Empleado;    
use App\Models\general\Integra;
use App\Models\general\AceptaAviso;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;



class EmpleadoController extends Controller{

    public function index(){       
         // Realizar la consulta y devolver los resultados
            $personas = Persona::leftJoin('pais', 'persona.idPais', '=', 'pais.idPais')
                                ->join('empleado', 'empleado.uid', '=', 'persona.uid')
                                ->leftJoin('puestos as tc', 'tc.idPuesto', '=', 'empleado.idPuesto')                                
                                ->leftJoin('tipoContrato', 'tipoContrato.idTipoContrato', '=', 'empleado.idTipoContrato')                                
                              
                                ->leftJoin('edoCivil', 'persona.idEdoCivil', '=', 'edoCivil.idEdoCivil')
                                ->leftJoin('estado', function($join) {
                                    $join->on('persona.idPais', '=', 'estado.idPais')
                                        ->on('persona.idEstado', '=', 'estado.idEstado');
                                })
                                ->leftJoin('ciudad', function($join) {
                                    $join->on('persona.idPais', '=', 'ciudad.idPais')
                                        ->on('persona.idEstado', '=', 'ciudad.idEstado')
                                        ->on('persona.idCiudad', '=', 'ciudad.idCiudad');
            })
            ->select(
                'persona.uid',
                'persona.curp',
                'persona.nombre',
                'persona.primerApellido',
                'persona.segundoApellido',
                'persona.fechaNacimiento',
                'persona.sexo',
                'edoCivil.idEdoCivil',
                'edoCivil.descripcion as descripcionEdoCivil',
                'pais.idPais',
                'pais.descripcion as paisDescripcion',
                'estado.idEstado',
                'estado.descripcion as estadoDescripcion',
                'ciudad.idCiudad',
                'ciudad.descripcion',
                'empleado.fechainicio',
                'empleado.fechabaja',
                'empleado.idTipoContrato',
                'empleado.gradoestudios',
                'empleado.idPuesto',
                'tc.descripcion as puesto',
                'tipoContrato.descripcion as tipoContrato'
            )
            ->distinct()
            ->get();   

        if ($personas->isEmpty()) 
            return $this->returnEstatus('No se encontraron personas.', 200, null);
        
        return $this->returnData('personas', $personas, 200);
    }

    public function store(Request $request){
        $validator = $this->validatePersona($request);

        if ($validator->fails())
            return $this->returnEstatus('Error en la validación de los datos',400,$validator->errors());

        // empleado.idRegimenFiscal es obligatorio (llave a regimenFiscal). Si la pantalla aún no lo manda
        // se usa 1 (RESICO), el régimen que tienen los empleados registrados.
        $idRegimenFiscal = (int) ($request->input('idRegimenFiscal') ?: 1);
        if (!DB::table('regimenFiscal')->where('idRegimenFiscal', $idRegimenFiscal)->exists())
            return $this->returnEstatus('Error en la validación de los datos', 400, ['idRegimenFiscal' => ['El régimen fiscal no existe.']]);

         //Valido si la persona ya existe
         $curp = strtoupper(trim($request->curp));
         $uidExistente = Persona::where('curp', $curp)->value('uid');

         if ($uidExistente && Empleado::where('uid', $uidExistente)->where('secuencia', 1)->exists())
            return $this->returnEstatus('Error en la validación de los datos', 400, ['curp' => ['Esta CURP ya está registrada como empleado.']]);

        // Todo o nada: si el empleado no se guarda tampoco queda la persona sin empleado
        $newId = DB::transaction(function () use ($request, $curp, $uidExistente, $idRegimenFiscal) {
            if (!$uidExistente) {
                $maxId = Persona::max('uid');
                $newId = $maxId ? $maxId + 1 : 1;
                Persona::create([
                                'uid' => $newId,
                                'curp' => $curp,
                                'nombre' => strtoupper(trim($request->nombre)),
                                'primerApellido' => strtoupper(trim($request->primerApellido)),
                                'segundoApellido' => strtoupper(trim($request->segundoApellido)),
                                'fechaNacimiento' => strtoupper(trim($request->fechaNacimiento)),
                                'sexo' => strtoupper(trim($request->sexo)),
                                'idPais' =>$request->idPais,
                                'idEstado' => $request->idEstado,
                                'idCiudad' => $request->idCiudad,
                                'idEdoCivil' => $request->idEdoCivil
                ]);
            } else { // La persona ya existe (por ejemplo como alumno): se le agrega el rol de empleado
                $newId = $uidExistente;
            }

            // Rol EMPLEADO (idRol 1) en integra, tanto para persona nueva como existente
            if (!Integra::where('uid', $newId)->where('idRol', 1)->exists())
                Integra::create(['uid' => $newId,'secuencia' =>1,'idRol'=> 1]);

            Empleado::create([
                                'uid'=> $newId,
                                'secuencia'=>1,
                                'idRegimenFiscal'=>$idRegimenFiscal,
                                'fechainicio'=>$request->fechainicio,
                                'fechabaja'=>$request->fechabaja,
                                'gradoEstudios'=>$request->gradoEstudios,
                                'idTipoContrato'=>$request->idTipoContrato,
                                'idPuesto'=>$request->idPuesto
            ]);

            return $newId;
        });

        return response()->json([
                                'status' => 200,
                                'uid' => $newId,
                                'message' => 'Empleado creado con exito'
                                ]);  
    }

    private function validatePersona(Request $request){
        return Validator::make($request->all(), [
                                        'curp' => 'required|min:18|max:18',
                                        'nombre' => 'required|max:255',
                                        'primerApellido' => 'required|max:255',
                                        'segundoApellido' => 'required|max:255',
                                        'fechaNacimiento' => 'required|date_format:Y-m-d',
                                        'sexo' => 'required|max:255',
                                        'idPais' => 'required|numeric|max:255',
                                        'idEstado' => 'required|numeric|max:255',
                                        'idCiudad' => 'required|numeric|max:255',
                                        'idEdoCivil' => 'required|numeric|max:255',
                                        'fechainicio'=> 'required|date_format:Y-m-d',
                                        'gradoEstudios'=> 'required|max:5',
                                        'idPuesto'=> 'required|max:5',
                                        'idTipoContrato'=> 'required|numeric|max:5',
                                        'idRegimenFiscal'=> 'nullable|integer'
        ]);
    }

     // PUT /empleados/{uid}; también acepta PUT /empleados con el uid en el cuerpo, como lo declaraba la ruta anterior
     public function update(Request $request, $uid = null){
        $uid = (int) ($uid ?? $request->input('uid'));
        if (!$uid)
            return $this->returnEstatus('Error en la validación de los datos', 400, ['uid' => ['Indica el empleado a modificar.']]);

        $validator = $this->validatePersona($request);

        if ($validator->fails())
            return $this->returnEstatus('Error en la validación de los datos',400,$validator->errors());

        $persona = Persona::find($uid);
        if (!$persona || !Empleado::where('uid', $uid)->where('secuencia', 1)->exists())
            return $this->returnEstatus('Empleado no encontrado', 404, null);

        // La CURP no puede quedar repetida con la de otra persona
        $curp = strtoupper(trim($request->curp));
        if (Persona::where('curp', $curp)->where('uid', '<>', $uid)->exists())
            return $this->returnEstatus('Error en la validación de los datos', 400, ['curp' => ['Esta CURP ya pertenece a otra persona.']]);

        $camposEmpleado = [
            'fechainicio' => $request->fechainicio,
            'gradoEstudios' => $request->gradoEstudios,
            'idPuesto' => $request->idPuesto,
            'idTipoContrato' => $request->idTipoContrato,
        ];
        // fechabaja e idRegimenFiscal solo cambian si llegan, para no borrarlos desde pantallas que no los mandan
        if ($request->has('fechabaja'))
            $camposEmpleado['fechabaja'] = $request->input('fechabaja') ?: null;
        if ($request->filled('idRegimenFiscal')) {
            if (!DB::table('regimenFiscal')->where('idRegimenFiscal', (int) $request->idRegimenFiscal)->exists())
                return $this->returnEstatus('Error en la validación de los datos', 400, ['idRegimenFiscal' => ['El régimen fiscal no existe.']]);
            $camposEmpleado['idRegimenFiscal'] = (int) $request->idRegimenFiscal;
        }

        DB::transaction(function () use ($persona, $request, $curp, $uid, $camposEmpleado) {
            $persona->curp = $curp;
            $persona->nombre = strtoupper(trim($request->nombre));
            $persona->primerApellido = strtoupper(trim($request->primerApellido));
            $persona->segundoApellido = strtoupper(trim($request->segundoApellido));
            $persona->fechaNacimiento = $request->fechaNacimiento;
            $persona->sexo = strtoupper(trim($request->sexo));
            $persona->idPais = $request->idPais;
            $persona->idEstado = $request->idEstado;
            $persona->idCiudad = $request->idCiudad;
            $persona->idEdoCivil = $request->idEdoCivil;
            $persona->save();

            // empleado tiene llave compuesta; se actualiza con consulta, no con el modelo
            DB::table('empleado')->where('uid', $uid)->where('secuencia', 1)->update($camposEmpleado);
        });

        $empleado = DB::table('empleado')->where('uid', $uid)->where('secuencia', 1)->first();

        return $this->returnData('empleado',$empleado,200);
     }
    
    /**
     * PUT /empleados/{uid}/baja
     * Body: {"fechabaja": "2026-11-30"}. Registra o cambia la fecha de baja del empleado.
     */
    public function registrarBaja(Request $request, $uid)
    {
        $validator = Validator::make($request->all(), [
            'fechabaja' => 'required|date_format:Y-m-d',
        ], [
            'fechabaja.required' => 'Indica la fecha de baja.',
            'fechabaja.date_format' => 'La fecha de baja debe tener el formato AAAA-MM-DD.',
        ]);

        if ($validator->fails())
            return $this->returnEstatus('Error en la validación de los datos', 400, $validator->errors());

        $empleado = DB::table('empleado')->where('uid', (int) $uid)->where('secuencia', 1)->first();
        if (!$empleado)
            return $this->returnEstatus('Empleado no encontrado', 404, null);

        // La baja no puede ser anterior al inicio del contrato
        if ($empleado->fechainicio && $request->fechabaja < substr($empleado->fechainicio, 0, 10))
            return $this->returnEstatus('Error en la validación de los datos', 400, [
                'fechabaja' => ['La fecha de baja no puede ser anterior a la fecha de inicio (' . substr($empleado->fechainicio, 0, 10) . ').'],
            ]);

        DB::table('empleado')->where('uid', (int) $uid)->where('secuencia', 1)
            ->update(['fechabaja' => $request->fechabaja]);

        return $this->returnData('empleado', $this->empleadoBaja((int) $uid), 200);
    }

    /**
     * DELETE /empleados/{uid}/baja
     * Quita la fecha de baja: el empleado vuelve a quedar activo.
     */
    public function quitarBaja($uid)
    {
        if (!DB::table('empleado')->where('uid', (int) $uid)->where('secuencia', 1)->exists())
            return $this->returnEstatus('Empleado no encontrado', 404, null);

        DB::table('empleado')->where('uid', (int) $uid)->where('secuencia', 1)
            ->update(['fechabaja' => null]);

        return $this->returnData('empleado', $this->empleadoBaja((int) $uid), 200);
    }

    private function empleadoBaja(int $uid)
    {
        $e = DB::table('empleado')->where('uid', $uid)->where('secuencia', 1)
            ->select('uid', 'fechainicio', 'fechabaja')->first();

        return [
            'uid' => (int) $e->uid,
            'fechainicio' => $e->fechainicio ? substr($e->fechainicio, 0, 10) : null,
            'fechabaja' => $e->fechabaja ? substr($e->fechabaja, 0, 10) : null,
            'activo' => $e->fechabaja === null,
        ];
    }

    public function destroy($uid){

        // Si la persona tiene otro rol (alumno, aspirante) se conserva su aviso de privacidad
        $tieneOtrosRoles = Integra::where('uid', $uid)->where('idRol', '<>', 1)->exists();

        try {
            // Todo o nada: si el disparador rechaza la baja no se borra el aviso ni la integra
            $empleados = DB::transaction(function () use ($uid, $tieneOtrosRoles) {
                if (!$tieneOtrosRoles)
                    AceptaAviso::where('uid', $uid)->delete();
                $empleados = Empleado::where('uid', $uid)->delete();
                // Solo el rol EMPLEADO (idRol 1); los demás roles de la persona no se tocan
                Integra::where('uid', $uid)->where('idRol', 1)->delete();
                return $empleados;
            });
        } catch (QueryException $e) {
            // SIGNAL SQLSTATE '45000' del disparador: se regresa solo su mensaje, sin el SQL
            if (($e->errorInfo[0] ?? null) === '45000')
                return $this->returnEstatus($e->errorInfo[2] ?? 'No se puede eliminar el empleado.', 409, null);
            throw $e;
        }

        if (!$empleados)
            return $this->returnEstatus('Empleado no encontrado',404,null);       
        return $this->returnEstatus('Empleado eliminada exitosamente',200,null);   
    }

   
    // Columnas del catálogo de empleados: clave => [encabezado, ancho PDF, ancho Excel (caracteres)].
    // Ancho PDF en px de TCPDF (1 px = 1 pt). Carta horizontal con márgenes de 15 mm deja ~707: no pasar de ahí.
    // Medidos con TCPDF para que en una línea quepan el UID de 7 dígitos, la CURP (hasta 20 caracteres), las fechas dd/mm/aaaa
    // (celdas con 5 px de relleno) y los encabezados, que se imprimen en 12 pt negritas.
    // Cada encabezado deja ~10 px libres para no pegarse al siguiente (el encabezado no lleva relleno).
    // Nombre y puesto se reparten el resto y, si son largos, pasan a una segunda línea sin encimarse.
    private const COLUMNAS_REPORTE = [
        'uid'             => ['UID',        50,  10],
        'nombre'          => ['NOMBRE',     158, 40],
        'curp'            => ['CURP',       134, 22],
        'fechaNacimiento' => ['FCH. NAC.',  70,  13],
        'edoCivil'        => ['EDO. CIVIL', 74,  14],
        'puesto'          => ['PUESTO',     98,  32],
        'activo'          => ['ACTIVO',     56,  9],
        'fechaBaja'       => ['FCH. BAJA',  65,  13],
    ];

    /**
     * Filas del catálogo de empleados, ya formateadas para PDF y Excel.
     * Activo = sin fecha de baja (mismo criterio que empleadoBaja()).
     */
    private function datosReporte(): array
    {
        $fecha = fn ($valor) => $valor ? date('d/m/Y', strtotime(substr($valor, 0, 10))) : '';

        return DB::table('empleado')
            ->leftJoin('persona', 'empleado.uid', '=', 'persona.uid')
            ->leftJoin('edoCivil', 'persona.idEdoCivil', '=', 'edoCivil.idEdoCivil')
            ->leftJoin('puestos as tc', 'tc.idPuesto', '=', 'empleado.idPuesto')
            ->where('empleado.secuencia', 1)
            ->orderBy('empleado.uid')
            ->select(
                'empleado.uid',
                'persona.nombre',
                'persona.primerApellido',
                'persona.segundoApellido',
                'persona.curp',
                'persona.fechaNacimiento',
                'edoCivil.descripcion as edoCivil',
                'tc.descripcion as puesto',
                'empleado.fechabaja'
            )
            ->get()
            ->map(fn ($e) => [
                'uid'             => (int) $e->uid,
                // El nombre se arma en PHP: CONCAT en MySQL da NULL si falta un apellido
                'nombre'          => trim(implode(' ', array_filter([$e->nombre, $e->primerApellido, $e->segundoApellido]))),
                'curp'            => (string) $e->curp,
                'fechaNacimiento' => $fecha($e->fechaNacimiento),
                'edoCivil'        => trim((string) $e->edoCivil),
                'puesto'          => trim((string) $e->puesto),
                'activo'          => $e->fechabaja === null ? 'SÍ' : 'NO',
                'fechaBaja'       => $fecha($e->fechabaja),
            ])
            ->all();
    }

    public function generaReporte(){
        $data = $this->datosReporte();

        if (empty($data)) {
            return response()->json([
                'status' => 500,
                'message' => 'No hay datos para generar el reporte'
            ]);
        }

        $columnas = self::COLUMNAS_REPORTE;
        $pdfController = new pdfController();

        return $pdfController->generateReport($data,
                                              array_column($columnas, 1), // Anchos de columna
                                              array_keys($columnas),      // Claves
                                              'CATÁLOGO DE EMPLEADOS',
                                              array_column($columnas, 0), // Encabezados
                                              'L', 'letter',
                                              'empleados_rpt.pdf'
        );
    }

    public function exportaExcel() {
        // Ruta del archivo a almacenar en el disco público
        $path = storage_path('app/public/empleados_rpt.xlsx');
        $columnas = self::COLUMNAS_REPORTE;

        // Mismas filas que el PDF, con anchos fijos por columna y encabezado en negritas
        $export = new class(array_map('array_values', $this->datosReporte()), $columnas) implements
            FromArray, WithHeadings, WithColumnWidths, WithStyles {
            public function __construct(private array $filas, private array $columnas) {}

            public function array(): array { return $this->filas; }

            public function headings(): array { return array_column($this->columnas, 0); }

            public function columnWidths(): array {
                $anchos = [];
                foreach (array_values($this->columnas) as $i => $columna)
                    $anchos[Coordinate::stringFromColumnIndex($i + 1)] = $columna[2];
                return $anchos;
            }

            public function styles(Worksheet $hoja) {
                return [1 => ['font' => ['bold' => true]]];
            }
        };

        // Guardar el archivo en el disco público
        Excel::store($export, 'empleados_rpt.xlsx', 'public');

        // Verifica si el archivo existe usando Storage de Laravel
        if (file_exists($path))  {
            return response()->json([
                'status' => 200,
                'message' => config('siaweb.reportes_url') . 'empleados_rpt.xlsx' // URL pública para descargar el archivo
            ]);
        } else {
            return response()->json([
                'status' => 500,
                'message' => 'Error al generar el reporte '
            ]);
        }
    }
}
