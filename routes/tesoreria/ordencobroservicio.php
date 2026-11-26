<?php
use App\Http\Controllers\Api\tesoreria\OrdenCobroServicioController;
use Illuminate\Support\Facades\Route;

Route::get('/{idNivel}/disponibles', [OrdenCobroServicioController::class, 'disponibles'])->whereNumber('idNivel');
Route::get('/{idNivel}', [OrdenCobroServicioController::class, 'show'])->whereNumber('idNivel');
Route::put('/{idNivel}', [OrdenCobroServicioController::class, 'update'])->whereNumber('idNivel');
