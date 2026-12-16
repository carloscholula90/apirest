<?php  
use App\Http\Controllers\Api\general\PersonaController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route; 


Route::post('/generaReporte', [PersonaController::class, 'generaReportePersonas']);
Route::get('/buscar/{var}', [PersonaController::class, 'getPersonasLike']);
Route::get('/contacto/{id}', [PersonaController::class, 'recovery']);
// ?tipo=alumno|empleado; ruta fija antes de /{id} (B6)
Route::get('/curp/{curp}', [PersonaController::class, 'buscaPorCurp']);
Route::get('/{id}', [PersonaController::class, 'show']);
Route::get('/', [PersonaController::class, 'index']);
Route::post('/create', [PersonaController::class, 'store']);
Route::put('/{id}', [PersonaController::class, 'update']);
Route::delete('/{id}', [PersonaController::class, 'destroy']);   
  
