<?php
use App\Http\Controllers\Api\general\RegimenFiscalController;
use Illuminate\Support\Facades\Route;

Route::get('/', [RegimenFiscalController::class, 'index']);
Route::get('/activos', [RegimenFiscalController::class, 'activos']);
