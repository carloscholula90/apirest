<?php
use App\Http\Controllers\Api\escolar\DuracionSesionController;
use Illuminate\Support\Facades\Route;

// Rutas fijas antes de las de parámetro (B6); la llave es nivel + turno (B8)
Route::get('/', [DuracionSesionController::class, 'index']);
Route::post('/create', [DuracionSesionController::class, 'store']);
Route::get('/{idNivel}/{idTurno}', [DuracionSesionController::class, 'show'])
    ->whereNumber('idNivel')
    ->whereNumber('idTurno');
Route::put('/{idNivel}/{idTurno}', [DuracionSesionController::class, 'update'])
    ->whereNumber('idNivel')
    ->whereNumber('idTurno');
Route::delete('/{idNivel}/{idTurno}', [DuracionSesionController::class, 'destroy'])
    ->whereNumber('idNivel')
    ->whereNumber('idTurno');
