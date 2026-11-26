<?php

namespace App\Http\Controllers\Api\tesoreria;  
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\tesoreria\Servicio;
use App\Models\tesoreria\ServiciosPeriodo;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Api\serviciosGenerales\pdfController;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Controllers\Api\serviciosGenerales\GenericTableExportEsp;

class ServiciosController extends Controller
{

     protected $pdfController;

    // Inyección de la clase PdfReportGenerator
    public function __construct(pdfController $pdfController)
    {
        $this->pdfController = $pdfController;
    }

     /**
     * Display a listing of the resource.
     */
    public function index(){
        return DB::select("
            SELECT s.idServicio, s.descripcion, CASE WHEN s.tarjeta = 1 THEN 'S' ELSE 'N' END tarjeta, 
                   CASE WHEN s.efectivo = 1 THEN 'S' ELSE 'N' END efectivo,
                   CASE WHEN s.cargoAutomatico = 1 THEN 'S' ELSE 'N' END cargoAutomatico,
                   s.tipoEdoCta,
                   s.tipoCobro,
                   CASE WHEN s.mostrarFichaPago = 1 THEN 'S' ELSE 'N' END mostrarFichaPago,
                   CASE WHEN s.obligatorio = 1 THEN 'S' ELSE 'N' END obligatorio
            FROM servicio s
            ORDER BY s.idServicio");
    }

    /*
     * tipoCobro, mostrarFichaPago y obligatorio son opcionales para no romper las pantallas que aún
     * no los mandan. Los indicadores aceptan 1/0, true/false o S/N, igual que los muestra index().
     */
    private function normalizarCampos(Request $request)
    {
        foreach (['mostrarFichaPago', 'obligatorio'] as $campo) {
            $valor = $request->input($campo);
            if (is_string($valor) && in_array(strtoupper(trim($valor)), ['S', 'N'], true)) {
                $request->merge([$campo => strtoupper(trim($valor)) === 'S' ? 1 : 0]);
            }
        }
        if (is_string($request->input('tipoCobro'))) {
            $request->merge(['tipoCobro' => strtoupper(trim($request->input('tipoCobro')))]);
        }
    }

    private function reglasCamposCobro()
    {
        return [
            'tipoCobro' => 'nullable|in:SECUENCIAL,ESPECIFICO',
            'mostrarFichaPago' => 'sometimes|boolean',
            'obligatorio' => 'sometimes|boolean',
        ];
    }

    // Solo los campos de cobro que llegaron en la petición; los que no llegan no se sobrescriben
    private function camposCobro(Request $request)
    {
        $campos = [];
        if ($request->has('tipoCobro')) {
            $campos['tipoCobro'] = $request->input('tipoCobro') ?: null;
        }
        foreach (['mostrarFichaPago', 'obligatorio'] as $campo) {
            if ($request->has($campo)) {
                $campos[$campo] = filter_var($request->input($campo), FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
            }
        }
        return $campos;
    }

 public function store(Request $request) {

        $this->normalizarCampos($request);

        $validator = Validator::make($request->all(), array_merge([
                                    'descripcion' => 'required|max:80',
                                    'efectivo' => 'required|numeric',
                                    'tarjeta' => 'required|numeric',
                                    'cargoAutomatico' => 'required|numeric',
                                    'tipoEdoCta' => 'required|numeric'
        ], $this->reglasCamposCobro()), [
                                    'tipoCobro.in' => 'El tipo de cobro debe ser SECUENCIAL o ESPECIFICO.',
        ]);

        if ($validator->fails())
            return $this->returnEstatus('Error en la validación de los datos',400,$validator->errors());

            $maxId = Servicio::max('idServicio');
            $idServicio = $maxId ? $maxId + 1 : 1;
            // mostrarFichaPago y obligatorio en 0 si no llegan (mostrarFichaPago no admite nulos)
            $servicio = Servicio::create(array_merge([
                                'idServicio' => $idServicio,
                                'descripcion' => strtoupper(trim($request->descripcion)),
                                'efectivo' => $request->efectivo,
                                'tarjeta' => $request->tarjeta,
                                'cargoAutomatico' => $request->cargoAutomatico,
                                'tipoEdoCta'=> $request->tipoEdoCta,
                                'mostrarFichaPago' => 0,
                                'obligatorio' => 0,
                    ], $this->camposCobro($request)));

        return $this->returnData('servicios',null,200);
    }

    public function destroy($idServicio)
    {
        $destroy = DB::table('servicio')
                            ->where('idServicio', $idServicio)
                            ->delete();

        if ($destroy == 0) 
            return $this->returnEstatus('Error en la eliminacion', 404, null);
                
        return $this->returnEstatus('Registro eliminado',200,null); 
    }

     public function update(Request $request) {
        
        $this->normalizarCampos($request);

        $validator = Validator::make($request->all(), array_merge([
                                    'efectivo' => 'required|numeric',
                                    'tarjeta' => 'required|numeric',
                                    'descripcion' => 'required|max:80',
                                    'idServicio' => 'required|numeric',
                                    'cargoAutomatico' => 'required|numeric',
                                    'tipoEdoCta' => 'required|numeric'
        ], $this->reglasCamposCobro()), [
                                    'tipoCobro.in' => 'El tipo de cobro debe ser SECUENCIAL o ESPECIFICO.',
        ]);

        if ($validator->fails())
            return $this->returnEstatus('Error en la validación de los datos',400,$validator->errors());

        if (!DB::table('servicio')->where('idServicio', $request->idServicio)->exists())
            return $this->returnEstatus('El servicio no existe', 404, null);

        // Antes apuntaba a serviciosPeriodo, que no existe en la base; el catálogo es la tabla servicio
        DB::table('servicio')
                ->where('idServicio', $request->idServicio)
                ->update(array_merge(['efectivo' => $request->efectivo,
                          'tarjeta' => $request->tarjeta,
                          'descripcion' => strtoupper(trim($request->descripcion)),
                          'cargoAutomatico' => $request->cargoAutomatico,
                          'tipoEdoCta' => $request->tipoEdoCta
                        ], $this->camposCobro($request)));

        return $this->returnData('servicios',null,200);
    }    

       // Función para generar el reporte de personas
      public function generaReporte(){
        
         $datos = DB::table('servicio as s')
                ->select([
            's.idServicio',
            's.descripcion',            
            's.tipoEdoCta',
            DB::raw("CASE WHEN s.tarjeta = 1 THEN 'S' ELSE 'N' END AS tarjeta"),
            DB::raw("CASE WHEN s.efectivo = 1 THEN 'S' ELSE 'N' END AS efectivo"),
            DB::raw("CASE WHEN s.cargoAutomatico = 1 THEN 'S' ELSE 'N' END AS cargoAutomatico"),
            DB::raw("COALESCE(s.tipoCobro, '') AS tipoCobro"),
            DB::raw("CASE WHEN s.mostrarFichaPago = 1 THEN 'S' ELSE 'N' END AS mostrarFichaPago"),
            DB::raw("CASE WHEN s.obligatorio = 1 THEN 'S' ELSE 'N' END AS obligatorio"),
        ])
        ->orderBy('s.descripcion')
        ->get(); // <- devuelve una Collection
     
         // Si no hay personas, devolver un mensaje de error
         if ($datos->isEmpty())
             return $this->returnEstatus('No se encontraron datos para generar el reporte',404,null);
         
         $headers = ['ID SERVICIO','DESCRIPCION','TIPO EDO CTA','EFECTIVO','TARJETA','CARGA AUTOMATICO','TIPO COBRO','FICHA PAGO','OBLIGATORIO'];
         $columnWidths = [60,190,70,60,60,80,80,60,70];   
         $keys = ['idServicio','descripcion','tipoEdoCta','efectivo','tarjeta','cargoAutomatico','tipoCobro','mostrarFichaPago','obligatorio'];
        
         $datosArray = $datos->map(function ($item) {
            return (array) $item;
         })->toArray(); 
         return $this->pdfController->generateReport($datosArray,$columnWidths,$keys , 'REPORTE DE SERVICIOS', $headers,'L','letter','rptReporteServicios.pdf');
    } 
     
    public function exportaExcel() {  
        // Ruta del archivo a almacenar en el disco público
        $path = storage_path('app/public/serviciosRpt.xlsx');
        $selectColumns = ['idServicio', 'descripcion',
                    "tipoEdoCta", 
                    DB::raw('CASE WHEN tarjeta = 1 THEN "S" ELSE "N" END tarjeta'),
                    DB::raw('CASE WHEN efectivo = 1 THEN "S" ELSE "N" END as efectivo'),           
                    DB::raw('CASE WHEN cargoAutomatico = 1 THEN "S" ELSE "N" END as cargoAutomatico'),
                    'tipoCobro',
                    DB::raw('CASE WHEN mostrarFichaPago = 1 THEN "S" ELSE "N" END as mostrarFichaPago'),
                    DB::raw('CASE WHEN obligatorio = 1 THEN "S" ELSE "N" END as obligatorio')]; // Seleccionar columnas específicas
        $namesColumns = ['ID SERVICIO','DESCRIPCION','TIPO EDO CTA','EFECTIVO','TARJETA','CARGA AUTOMATICO','TIPO COBRO','FICHA PAGO','OBLIGATORIO'];
        $export = new GenericTableExportEsp('servicio', 'descripcion', [], ['idServicio'], ['asc'], $selectColumns, [],$namesColumns);

        // Guardar el archivo en el disco público
        Excel::store($export, 'serviciosRpt.xlsx', 'public');
       
        // Verifica si el archivo existe usando Storage de Laravel
        if (file_exists($path))  {  
            return response()->json([
                'status' => 200,  
                'message' => 'https://reportes.pruebas.siaweb.com.mx/storage/app/public/serviciosRpt.xlsx' // URL pública para descargar el archivo
            ]);
        } else {
            return response()->json([
                'status' => 500,
                'message' => 'Error al generar el reporte '
            ]);
        }  
    }
}