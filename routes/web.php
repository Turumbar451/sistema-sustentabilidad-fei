<?php

use App\Enums\RolSistemaEnum;
use App\Http\Controllers\AccesoInstitucionalController;
use App\Http\Controllers\AccesoLocalController;
use App\Http\Controllers\AccionSustentabilidadController;
use App\Http\Controllers\EvaluacionPropuestaController;
use Illuminate\Support\Facades\Route;

Route::get('/', [AccionSustentabilidadController::class, 'consultar'])
    ->name('acciones.consultar');

Route::middleware('rol:'.implode(',', [
    RolSistemaEnum::Estudiante->value,
    RolSistemaEnum::Maestro->value,
    RolSistemaEnum::CoordinadoraSustentabilidad->value,
]))->group(function (): void {
    Route::get('/mis-propuestas', [AccionSustentabilidadController::class, 'misPropuestas'])
        ->name('acciones.mis-propuestas');

    Route::get('/mis-propuestas/{accionSustentabilidad}', [AccionSustentabilidadController::class, 'mostrarDetallePropia'])
        ->whereNumber('accionSustentabilidad')
        ->name('acciones.mis-propuestas.detalle');

    Route::get('/acciones/registrar', [AccionSustentabilidadController::class, 'mostrarFormularioRegistro'])
        ->name('acciones.formulario-registro');

    Route::post('/acciones', [AccionSustentabilidadController::class, 'registrar'])
        ->name('acciones.registrar');
});

Route::middleware('rol:'.implode(',', [
    RolSistemaEnum::Estudiante->value,
    RolSistemaEnum::Maestro->value,
]))->group(function (): void {
    Route::get('/mis-propuestas/{accionSustentabilidad}/editar', [AccionSustentabilidadController::class, 'editar'])
        ->whereNumber('accionSustentabilidad')
        ->name('acciones.editar');

    Route::put('/mis-propuestas/{accionSustentabilidad}', [AccionSustentabilidadController::class, 'actualizar'])
        ->whereNumber('accionSustentabilidad')
        ->name('acciones.actualizar');
});

Route::middleware('rol:'.RolSistemaEnum::CoordinadoraSustentabilidad->value)->group(function (): void {
    Route::get('/evaluacion/propuestas', [EvaluacionPropuestaController::class, 'index'])
        ->name('evaluacion.propuestas.index');

    Route::get('/evaluacion/propuestas/{accionSustentabilidad}', [EvaluacionPropuestaController::class, 'mostrarDetalle'])
        ->whereNumber('accionSustentabilidad')
        ->name('evaluacion.propuestas.detalle');

    Route::post('/evaluacion/propuestas/{accionSustentabilidad}/dictaminar', [EvaluacionPropuestaController::class, 'dictaminar'])
        ->whereNumber('accionSustentabilidad')
        ->name('evaluacion.propuestas.dictaminar');
});

Route::get('/acciones/{accionSustentabilidad}', [AccionSustentabilidadController::class, 'mostrarDetalle'])
    ->whereNumber('accionSustentabilidad')
    ->name('acciones.detalle');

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
