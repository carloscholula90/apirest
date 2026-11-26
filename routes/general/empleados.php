<?php
use App\Http\Controllers\Api\general\EmpleadoController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route; 

Route::get('/', [EmpleadoController::class, 'index']);
Route::post('/create', [EmpleadoController::class, 'store']);  
Route::put('/{uid?}', [EmpleadoController::class, 'update'])->whereNumber('uid');
Route::put('/{uid}/baja', [EmpleadoController::class, 'registrarBaja'])->whereNumber('uid');
Route::delete('/{uid}/baja', [EmpleadoController::class, 'quitarBaja'])->whereNumber('uid');
Route::delete('/{uid}', [EmpleadoController::class, 'destroy']);
Route::post('/generaReporte', [EmpleadoController::class, 'generaReporte']);
Route::post('/imprimeXls', [EmpleadoController::class, 'exportaExcel']);       