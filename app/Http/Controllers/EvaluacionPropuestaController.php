<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\EstadoAccionEnum;
use App\Http\Requests\AccionSustentabilidad\DictaminarPropuestaRequest;
use App\Models\AccionSustentabilidad;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class EvaluacionPropuestaController
{
    public function index(Request $request): View
    {
        return view('evaluacion.index', [
            'acciones' => AccionSustentabilidad::paginarPropuestasParaEvaluacion(
                pagina: $request->integer('page', 1),
            ),
        ]);
    }

    public function mostrarDetalle(AccionSustentabilidad $accionSustentabilidad): View
    {
        $accionSustentabilidad->cargarRelacionesEvaluacion();

        return view('evaluacion.detalle', ['accion' => $accionSustentabilidad]);
    }

    public function dictaminar(
        DictaminarPropuestaRequest $request,
        AccionSustentabilidad $accionSustentabilidad,
    ): RedirectResponse {
        $estado = EstadoAccionEnum::from($request->validated('estado'));

        try {
            $accionSustentabilidad->dictaminar($estado, $request->user(), $request->validated('motivo'));
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['estado' => $exception->getMessage()]);
        }

        return to_route('evaluacion.propuestas.detalle', $accionSustentabilidad)
            ->with('status', 'Dictamen registrado. Estado de la propuesta: '.$estado->etiqueta().'.');
    }
}
