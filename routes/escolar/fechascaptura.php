<?php
use App\Http\Controllers\Api\escolar\FechasCapturaController;
use Illuminate\Support\Facades\Route;

Route::get('/{idNivel}/{idPeriodo}', [FechasCapturaController::class, 'show'])->whereNumber(['idNivel', 'idPeriodo']);
Route::put('/{idNivel}/{idPeriodo}', [FechasCapturaController::class, 'update'])->whereNumber(['idNivel', 'idPeriodo']);
Route::delete('/{idNivel}/{idPeriodo}/{parcial}', [FechasCapturaController::class, 'destroy'])->whereNumber(['idNivel', 'idPeriodo', 'parcial']);
