<?php

declare(strict_types=1);

use App\Enums\EstadoAccionEnum as Estado;
use App\Enums\RolSistemaEnum as Rol;
use App\Models\AccionSustentabilidad;
use App\Models\EstadoAccion;
use App\Models\HistorialEstadoAccion;
use App\Models\UsuarioInstitucional;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('permite al solicitante cancelar y conserva sus datos evidencias e historial', function (Rol $rol, Estado $estado): void {
    $this->travelTo('2026-12-09 10:00:00');
    Storage::fake('public');
    $solicitante = UsuarioInstitucional::factory()->conRol($rol)->create();
    $accion = AccionSustentabilidad::factory()->enEstado($estado)
        ->for($solicitante, 'solicitante')->create();
    $datosPrevios = $accion->refresh()->getAttributes();
    $historial = $accion->historialEstados()->create([
        'idEstadoAccion' => $accion->idEstadoAccion,
        'idUsuarioResponsable' => $solicitante->getKey(),
        'fechaCambio' => '2026-12-08 10:00:00',
        'motivo' => 'Registro anterior a la cancelación.',
    ]);
    $historialPrevio = $historial->getAttributes();
    Storage::disk('public')->put('evidencias/plan.pdf', 'Evidencia previa.');
    $evidencia = $accion->evidencias()->create([
        'nombreArchivo' => 'plan.pdf',
        'ubicacionArchivo' => 'evidencias/plan.pdf',
        'tipoArchivo' => 'application/pdf',
        'fechaCarga' => now(),
        'idUsuarioCarga' => $solicitante->getKey(),
    ]);
    $evidenciaPrevia = $evidencia->refresh()->getAttributes();

    $this->actingAs($solicitante)->get(route('acciones.mis-propuestas.detalle', $accion))
        ->assertOk()->assertSee('Confirmar cancelación')
        ->assertSee(route('acciones.cancelar', $accion), false);

    $this->post(route('acciones.cancelar', $accion), ['estado' => Estado::Aprobada->value])
        ->assertRedirect(route('acciones.mis-propuestas.detalle', $accion))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', "La propuesta {$accion->folio} fue cancelada.");

    expect($accion->refresh()->estadoAccion->nombre)->toBe(Estado::Cancelada);
    expect($accion->getAttributes())->toEqual(array_replace($datosPrevios, ['idEstadoAccion' => $accion->idEstadoAccion]));
    expect($historial->refresh()->getAttributes())->toEqual($historialPrevio);
    expect($accion->historialEstados()->count())->toBe(2);
    $this->assertDatabaseHas('HistorialEstadoAccion', [
        'idAccion' => $accion->getKey(),
        'idEstadoAccion' => $accion->idEstadoAccion,
        'idUsuarioResponsable' => $solicitante->getKey(),
        'fechaCambio' => '2026-12-09 10:00:00',
        'motivo' => 'Propuesta cancelada por el solicitante.',
    ]);
    expect($evidencia->refresh()->getAttributes())->toEqual($evidenciaPrevia);
    Storage::disk('public')->assertExists('evidencias/plan.pdf');
    $this->get(route('acciones.mis-propuestas.detalle', $accion))
        ->assertOk()->assertSee('Cancelada')->assertSee('Propuesta cancelada por el solicitante.')
        ->assertDontSee(route('acciones.cancelar', $accion), false)
        ->assertDontSee(route('acciones.editar', $accion), false);
    $this->get(route('acciones.mis-propuestas'))->assertOk()->assertSee($accion->folio)->assertSee('Cancelada');
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $this->actingAs($coordinadora)->get(route('evaluacion.propuestas.index'))->assertOk()->assertDontSee($accion->folio);
    $this->get(route('acciones.consultar'))->assertOk()->assertDontSee($accion->nombre);
    $this->get(route('acciones.detalle', $accion))->assertNotFound();
})->with(['estudiante' => Rol::Estudiante, 'maestro' => Rol::Maestro])
    ->with(['pendiente' => Estado::PendienteDeRevision, 'correcciones' => Estado::CorreccionesSolicitadas]);

it('rechaza cancelar la propuesta de otra persona sin modificarla', function (Rol $rol): void {
    $accion = AccionSustentabilidad::factory()->pendienteDeRevision()->create();
    $intruso = UsuarioInstitucional::factory()->conRol($rol)->create();
    $datosPrevios = $accion->refresh()->getAttributes();

    $this->actingAs($intruso)->post(route('acciones.cancelar', $accion))->assertForbidden();

    expect($accion->refresh()->getAttributes())->toEqual($datosPrevios);
    $this->assertDatabaseCount('HistorialEstadoAccion', 0);
})->with(['estudiante' => Rol::Estudiante, 'maestro' => Rol::Maestro]);

it('rechaza cancelar sin sesión', function (): void {
    $accion = AccionSustentabilidad::factory()->pendienteDeRevision()->create();
    $datosPrevios = $accion->refresh()->getAttributes();

    $this->post(route('acciones.cancelar', $accion))->assertForbidden();

    expect($accion->refresh()->getAttributes())->toEqual($datosPrevios);
    $this->assertDatabaseCount('HistorialEstadoAccion', 0);
});

it('rechaza al propietario sin un rol solicitante vigente incluso desde el dominio', function (?Rol $rol): void {
    $solicitante = $rol === null
        ? UsuarioInstitucional::factory()->create()
        : UsuarioInstitucional::factory()->conRol($rol)->create();
    $accion = AccionSustentabilidad::factory()->pendienteDeRevision()->for($solicitante, 'solicitante')->create();
    $datosPrevios = $accion->refresh()->getAttributes();

    $this->actingAs($solicitante)->post(route('acciones.cancelar', $accion))->assertForbidden();
    expect(fn () => $accion->cancelarPropuesta($solicitante))->toThrow(AuthorizationException::class);

    expect($accion->refresh()->getAttributes())->toEqual($datosPrevios);
    $this->assertDatabaseCount('HistorialEstadoAccion', 0);
})->with(['coordinadora' => Rol::CoordinadoraSustentabilidad, 'director' => Rol::Director, 'sin rol' => null]);

it('impide cancelar y oculta la confirmación en estados no permitidos', function (Estado $estado): void {
    $solicitante = UsuarioInstitucional::factory()->estudiante()->create();
    $accion = AccionSustentabilidad::factory()->enEstado($estado)->for($solicitante, 'solicitante')->create();
    $datosPrevios = $accion->refresh()->getAttributes();

    $this->actingAs($solicitante)->get(route('acciones.mis-propuestas.detalle', $accion))
        ->assertOk()->assertDontSee(route('acciones.cancelar', $accion), false);
    $this->post(route('acciones.cancelar', $accion))->assertForbidden();

    expect($accion->refresh()->getAttributes())->toEqual($datosPrevios);
    $this->assertDatabaseCount('HistorialEstadoAccion', 0);
})->with([
    'aprobada' => Estado::Aprobada, 'rechazada' => Estado::Rechazada,
    'en ejecución' => Estado::EnEjecucion, 'finalizada' => Estado::Finalizada, 'cancelada' => Estado::Cancelada,
]);

it('impide editar reenviar o dictaminar una propuesta cancelada y no duplica la cancelación', function (): void {
    $solicitante = UsuarioInstitucional::factory()->estudiante()->create();
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->pendienteDeRevision()->for($solicitante, 'solicitante')->create();
    $accion->cancelarPropuesta($solicitante);
    $datosPrevios = $accion->refresh()->getAttributes();
    $historialPrevio = $accion->historialEstados()->get()->map->getAttributes()->all();

    $this->actingAs($solicitante)->post(route('acciones.cancelar', $accion))->assertForbidden();
    $this->get(route('acciones.editar', $accion))->assertForbidden();
    $this->put(route('acciones.actualizar', $accion), [])->assertForbidden();
    $this->actingAs($coordinadora)->from(route('evaluacion.propuestas.detalle', $accion))
        ->post(route('evaluacion.propuestas.dictaminar', $accion), [
            'estado' => Estado::Aprobada->value, 'motivo' => 'No debe permitir aprobar una cancelada.',
        ])->assertSessionHasErrors('estado');

    expect($accion->refresh()->getAttributes())->toEqual($datosPrevios);
    expect($accion->historialEstados()->get()->map->getAttributes()->all())->toBe($historialPrevio);
});

it('revisa el estado persistido antes de cancelar una copia desactualizada', function (): void {
    $solicitante = UsuarioInstitucional::factory()->estudiante()->create();
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->pendienteDeRevision()->for($solicitante, 'solicitante')->create();
    $copiaAnterior = $accion->fresh()->load('estadoAccion');
    EstadoAccion::asegurar(Estado::Aprobada);
    $accion->dictaminar(Estado::Aprobada, $coordinadora, 'Propuesta aprobada antes de cancelar.');
    $historialPrevio = $accion->historialEstados()->get()->map->getAttributes()->all();

    expect(fn () => $copiaAnterior->cancelarPropuesta($solicitante))->toThrow(AuthorizationException::class);

    expect($accion->refresh()->estadoAccion->nombre)->toBe(Estado::Aprobada);
    expect($accion->historialEstados()->get()->map->getAttributes()->all())->toBe($historialPrevio);
});

it('revierte la cancelación si no se puede guardar su historial', function (): void {
    $solicitante = UsuarioInstitucional::factory()->estudiante()->create();
    $accion = AccionSustentabilidad::factory()->pendienteDeRevision()->for($solicitante, 'solicitante')->create();
    $datosPrevios = $accion->refresh()->getAttributes();
    $dispatcherOriginal = HistorialEstadoAccion::getEventDispatcher();
    HistorialEstadoAccion::setEventDispatcher(clone $dispatcherOriginal);
    HistorialEstadoAccion::creating(function (): void {
        throw new RuntimeException('No se pudo guardar la cancelación.');
    });

    try {
        expect(fn () => $accion->cancelarPropuesta($solicitante))
            ->toThrow(RuntimeException::class, 'No se pudo guardar la cancelación.');
    } finally {
        HistorialEstadoAccion::setEventDispatcher($dispatcherOriginal);
    }

    expect($accion->refresh()->getAttributes())->toEqual($datosPrevios);
    $this->assertDatabaseCount('HistorialEstadoAccion', 0);
});
