<?php
use App\Http\Controllers\Api\escolar\CapturaCalificacionesController;
use Illuminate\Support\Facades\Route;

Route::get('/{uid}/asignaturas', [CapturaCalificacionesController::class, 'asignaturas'])->whereNumber('uid');
Route::get('/grupo/{grupoSec}/excel', [CapturaCalificacionesController::class, 'descargarExcel'])->whereNumber('grupoSec');
Route::post('/grupo/{grupoSec}/excel', [CapturaCalificacionesController::class, 'leerExcel'])->whereNumber('grupoSec');
Route::get('/grupo/{grupoSec}', [CapturaCalificacionesController::class, 'grupo'])->whereNumber('grupoSec');
Route::put('/grupo/{grupoSec}', [CapturaCalificacionesController::class, 'guardar'])->whereNumber('grupoSec');
