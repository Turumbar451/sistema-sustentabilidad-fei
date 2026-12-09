<?php

use App\Http\Controllers\AccesoInstitucionalController;
use App\Http\Controllers\AccesoLocalController;
use Illuminate\Support\Facades\Route;

Route::get('/acceso-institucional', [AccesoInstitucionalController::class, 'mostrar'])
    ->name('acceso-institucional.mostrar');

Route::post('/acceso-institucional', [AccesoInstitucionalController::class, 'iniciar'])
    ->middleware('throttle:acceso-institucional')
    ->name('acceso-institucional.iniciar');

Route::get('/acceso-local', [AccesoLocalController::class, 'mostrar'])
    ->name('acceso-local.mostrar');

Route::post('/acceso-local', [AccesoLocalController::class, 'iniciar'])
    ->name('acceso-local.iniciar');

Route::post('/cerrar-sesion', [AccesoLocalController::class, 'cerrar'])
    ->name('sesion.cerrar');
