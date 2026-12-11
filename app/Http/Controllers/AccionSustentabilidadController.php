<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\AccionSustentabilidad\IncorporarEvidencias;
use App\Actions\AccionSustentabilidad\RegistrarPropuesta;
use App\Enums\RolSistemaEnum;
use App\Http\Requests\AccionSustentabilidad\ActualizarPropuestaRequest;
use App\Http\Requests\AccionSustentabilidad\IncorporarEvidenciasRequest;
use App\Http\Requests\AccionSustentabilidad\RegistrarAccionRequest;
use App\Models\AccionSustentabilidad;
use App\Models\EjeTrabajo;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AccionSustentabilidadController
{
    public function consultar(Request $request): View
    {
        $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        return view('accion-sustentabilidad.consultar', [
            'acciones' => AccionSustentabilidad::paginarAccionesPublicadas(
                pagina: $request->integer('page', 1),
            ),
        ]);
    }

    public function mostrarDetalle(Request $request, AccionSustentabilidad $accionSustentabilidad): View
    {
        abort_unless($accionSustentabilidad->esVisibleEnCatalogo(), 404);

        $accionSustentabilidad->cargarRelacionesConsulta();

        return view('accion-sustentabilidad.detalle', [
            'accion' => $accionSustentabilidad,
            'esCoordinadora' => $request->user()?->tieneRol(RolSistemaEnum::CoordinadoraSustentabilidad) ?? false,
        ]);
    }

    public function mostrarFormularioRegistro(Request $request): View
    {
        $esCoordinadora = $request->user()->tieneRol(RolSistemaEnum::CoordinadoraSustentabilidad);

        return view('accion-sustentabilidad.registrar', [
            'ejesTrabajo' => EjeTrabajo::obtenerTodos(),
            'esCoordinadora' => $esCoordinadora,
            'fechaMinima' => $esCoordinadora ? null : today()->toDateString(),
        ]);
    }

    public function misPropuestas(Request $request): View
    {
        return view('accion-sustentabilidad.mis-propuestas', [
            'esCoordinadora' => $request->user()->tieneRol(RolSistemaEnum::CoordinadoraSustentabilidad),
            'acciones' => AccionSustentabilidad::paginarPropuestasDelSolicitante(
                $request->user()->getKey(),
                pagina: $request->integer('page', 1),
            ),
        ]);
    }

    public function mostrarDetallePropia(Request $request, AccionSustentabilidad $accionSustentabilidad): View
    {
        abort_unless($accionSustentabilidad->idUsuarioSolicitante === $request->user()?->getKey(), 403);

        $accionSustentabilidad->cargarRelacionesDetallePropia();

        return view('accion-sustentabilidad.detalle-propia', [
            'accion' => $accionSustentabilidad,
            'esCoordinadora' => $request->user()->tieneRol(RolSistemaEnum::CoordinadoraSustentabilidad),
        ]);
    }

    public function editar(Request $request, AccionSustentabilidad $accionSustentabilidad): View
    {
        $accionSustentabilidad->autorizarEdicion($request->user());
        $accionSustentabilidad->cargarRelacionesDetallePropia();

        return view('accion-sustentabilidad.editar', [
            'accion' => $accionSustentabilidad,
            'ejesTrabajo' => EjeTrabajo::obtenerTodos(),
            'ultimaEvaluacion' => $accionSustentabilidad->ultimaEvaluacion(),
            'fechaMinima' => $request->user()->tieneRol(RolSistemaEnum::CoordinadoraSustentabilidad)
                ? null
                : today()->toDateString(),
        ]);
    }

    public function actualizar(ActualizarPropuestaRequest $request, AccionSustentabilidad $accionSustentabilidad): RedirectResponse
    {
        $accionSustentabilidad->actualizarPropuesta(
            $request->safe()->except('evidencias'),
            $request->file('evidencias', []),
            $request->user(),
        );

        return to_route('acciones.mis-propuestas.detalle', $accionSustentabilidad)
            ->with('status', "La propuesta {$accionSustentabilidad->folio} se guardó y quedó pendiente de revisión.");
    }

    public function cancelar(Request $request, AccionSustentabilidad $accionSustentabilidad): RedirectResponse
    {
        $accionSustentabilidad->cancelarPropuesta($request->user());

        return to_route('acciones.mis-propuestas.detalle', $accionSustentabilidad)
            ->with('status', "La propuesta {$accionSustentabilidad->folio} fue cancelada.");
    }

    public function incorporarEvidencias(
        IncorporarEvidenciasRequest $request,
        AccionSustentabilidad $accionSustentabilidad,
        IncorporarEvidencias $incorporarEvidencias,
    ): RedirectResponse {
        try {
            $accion = $incorporarEvidencias->ejecutar(
                $accionSustentabilidad,
                $request->file('evidencias', []),
                $request->user(),
                $request->safe()->except('evidencias'),
            );
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['evidencias' => $exception->getMessage()]);
        }

        return to_route('acciones.detalle', $accion)
            ->with('status', "Las evidencias de la acción {$accion->folio} se guardaron y su estado cambió a Finalizada.");
    }

    public function registrar(RegistrarAccionRequest $request, RegistrarPropuesta $registrarPropuesta): RedirectResponse
    {
        $accion = $registrarPropuesta->ejecutar(
            $request->safe()->except('evidencias'),
            $request->file('evidencias', []),
            $request->user(),
        );

        $esCoordinadora = $request->user()->tieneRol(RolSistemaEnum::CoordinadoraSustentabilidad);
        $tipoRegistro = $esCoordinadora ? 'acción' : 'propuesta';
        $ruta = $esCoordinadora
            ? 'acciones.consultar'
            : 'acciones.mis-propuestas';

        return to_route($ruta)
            ->with('status', "La {$tipoRegistro} {$accion->folio} se registró como {$accion->estadoAccion->nombre->value}.");
    }
}
