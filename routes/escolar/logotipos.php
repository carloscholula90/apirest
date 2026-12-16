<?php
use App\Http\Controllers\Api\escolar\LogotipoController;
use Illuminate\Support\Facades\Route;

// Rutas fijas antes de las de parámetro (B6)
Route::get('/', [LogotipoController::class, 'index']);
Route::post('/create', [LogotipoController::class, 'store']);
Route::get('/imagen/{archivo}', [LogotipoController::class, 'imagen'])
    ->where('archivo', '[A-Za-z0-9._-]+');
Route::get('/{idLogotipo}', [LogotipoController::class, 'show'])->whereNumber('idLogotipo');
Route::put('/{idLogotipo}', [LogotipoController::class, 'update'])->whereNumber('idLogotipo');
// Con archivo: PHP solo lee multipart en POST
Route::post('/{idLogotipo}/imagen', [LogotipoController::class, 'cambiarImagen'])->whereNumber('idLogotipo');
Route::delete('/{idLogotipo}', [LogotipoController::class, 'destroy'])->whereNumber('idLogotipo');
