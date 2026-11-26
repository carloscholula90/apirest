<?php

namespace App\Http\Controllers\Api\general;  
use App\Http\Controllers\Controller;
use App\Models\general\Contacto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Api\serviciosGenerales\pdfController;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Log;     
use App\Models\general\Persona;    
use App\Models\general\Empleado;    
use App\Models\general\Integra;
use App\Models\general\AceptaAviso;
use App\Http\Controllers\Api\serviciosGenerales\GenericTableExportEsp;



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
                if (!Integra::where('uid', $newId)->where('idRol', 1)->exists())
                    Integra::create(['uid' => $newId,'secuencia' =>1,'idRol'=> 1]);
            }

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

       $count = Integra::where('uid', $uid)->where('idRol',1)->count();

        if ($count > 1) {
            // Hay más de un registro
        } else{
              $deletedRows = AceptaAviso::where('uid', $uid)->delete();
              $persona = Persona::find($uid);
        }                        
        $deletedRows = Empleado::where('uid', $uid)->delete();       
        $integra = Integra::where('uid', $uid)->delete();

        if (!$integra) 
            return $this->returnEstatus('Empleado no encontrada',404,null);       
        return $this->returnEstatus('Empleado eliminada exitosamente',200,null);   
    }

   
    public function generaReporte(){
        $data = DB::table('empleado')
        ->leftJoin('persona', 'empleado.uid', '=', 'persona.uid')
                                ->leftJoin('edoCivil', 'persona.idEdoCivil', '=', 'edoCivil.idEdoCivil')
                                ->leftJoin('puestos as tc', 'tc.idPuesto', '=', 'empleado.idPuesto')  
                                ->select(
                                        'persona.uid',
                                         DB::raw("CONCAT(persona.nombre, ' ', persona.primerApellido, ' ', persona.segundoApellido) AS nombre"),
                                        'persona.curp',
                                        'persona.fechaNacimiento',
                                        'edoCivil.descripcion as descripcionEdoCivil',
                                        'tc.descripcion as puesto'
                                    )
                                    ->distinct()
                                    ->get();  

        if(empty($data)){
            return response()->json([
                'status' => 500,
                'message' => 'No hay datos para generar el reporte'
            ]);
        }

        // Convertir los datos a un formato de arreglo asociativo
         $dataArray = $data->map(function ($item) {            
            return (array) $item;
        })->toArray();

         // Generar el PDF
         $pdfController = new pdfController();
        
         return $pdfController->generateReport($dataArray,  // Datos
                                               [50,200,150,150,100,100], // Anchos de columna
                                               ['uid','nombre','curp','fechaNacimiento','descripcionEdoCivil','puesto'], // Claves
                                               'CATÁLOGO DE EMPLEADOS', // Título del reporte
                                               ['UID','NOMBRE','CURP','FCH NACIMIENTO','EDO CIVIL','PUESTO'], 'L','letter',// Encabezados   ,
                                               'empleados_rpt.pdf'
         );
    } 
      
    public function exportaExcel() {  
        // Ruta del archivo a almacenar en el disco público
        $path = storage_path('app/public/empleados_rpt.xlsx');
        $selectColumns = ['persona.uid', DB::raw("CONCAT(persona.nombre, ' ', persona.primerApellido, ' ', persona.segundoApellido) AS nombre"), 'persona.curp', 'persona.fechaNacimiento',
                                        'edoCivil.descripcion as descripcionEdoCivil',
                                        'tc.descripcion as puesto']; // Seleccionar columnas específicas
        $namesColumns = ['UID','NOMBRE','CURP','FCH NACIMIENTO','EDO CIVIL','PUESTO']; // Seleccionar columnas específicas
        
        $joins = [[ 'table' => 'empleado', // Tabla a unir   
                    'conditions' => [
                                    ['first' => 'empleado.uid', 'second' => 'persona.uid']
                    ],                    
                    'type' => 'inner' // Tipo de JOIN (en este caso LEFT JOIN)
                    ],
                    ['table' => 'edoCivil', // Tabla a unir
                    'conditions' => [
                         ['first' => 'persona.idEdoCivil', 'second' => 'edoCivil.idEdoCivil']
                    ],                     
                     'type' => 'left' // Tipo de JOIN (en este caso LEFT JOIN)
                    ],
                    ['table' => 'puestos as tc', // Tabla a unir
                    'conditions' => [
                         ['first' => 'tc.idPuesto', 'second' => 'empleado.idPuesto']
                    ],
                     'type' => 'left' // Tipo de JOIN (en este caso LEFT JOIN)
                    ]
            ]; 

        $export = new GenericTableExportEsp('persona', 'uid', [], ['persona.uid'], ['asc'], $selectColumns, $joins,$namesColumns);

        // Guardar el archivo en el disco público
        Excel::store($export, 'empleados_rpt.xlsx', 'public');
       
        // Verifica si el archivo existe usando Storage de Laravel
        if (file_exists($path))  {
            return response()->json([
                'status' => 200,  
                'message' => 'https://reportes.pruebas.siaweb.com.mx/storage/app/public/empleados_rpt.xlsx' // URL pública para descargar el archivo
            ]);
        } else {
            return response()->json([
                'status' => 500,
                'message' => 'Error al generar el reporte '
            ]);
        }  
    }
}
