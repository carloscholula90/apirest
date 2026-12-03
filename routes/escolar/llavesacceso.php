<?php
use App\Http\Controllers\Api\escolar\LlaveAccesoController;
use Illuminate\Support\Facades\Route;

Route::post('/', [LlaveAccesoController::class, 'store']);
Route::post('/reto', [LlaveAccesoController::class, 'reto']);
Route::post('/validar',[LlaveAccesoController::class, 'validar']);
Route::get('/{uid}/bitacora', [LlaveAccesoController::class, 'bitacora'])->whereNumber('uid');
Route::get('/{uid}', [LlaveAccesoController::class, 'index'])->whereNumber('uid');
