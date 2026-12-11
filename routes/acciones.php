<?php

use App\Enums\RolSistemaEnum;
use App\Http\Controllers\AccionSustentabilidadController;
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

    Route::post('/mis-propuestas/{accionSustentabilidad}/cancelar', [AccionSustentabilidadController::class, 'cancelar'])
        ->whereNumber('accionSustentabilidad')
        ->name('acciones.cancelar');
});

Route::get('/acciones/{accionSustentabilidad}', [AccionSustentabilidadController::class, 'mostrarDetalle'])
    ->whereNumber('accionSustentabilidad')
    ->name('acciones.detalle');

Route::post('/acciones/{accionSustentabilidad}/evidencias', [AccionSustentabilidadController::class, 'incorporarEvidencias'])
    ->middleware('rol:'.RolSistemaEnum::CoordinadoraSustentabilidad->value)
    ->whereNumber('accionSustentabilidad')
    ->name('acciones.incorporar-evidencias');
