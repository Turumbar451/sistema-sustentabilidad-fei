<?php

use App\Enums\RolSistemaEnum;
use App\Http\Controllers\EvaluacionPropuestaController;
use Illuminate\Support\Facades\Route;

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
