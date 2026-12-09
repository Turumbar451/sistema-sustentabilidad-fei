<?php

declare(strict_types=1);

use App\Enums\EstadoAccionEnum;
use App\Enums\RolSistemaEnum;
use App\Models\AccionSustentabilidad;
use App\Models\EstadoAccion;
use App\Models\HistorialEstadoAccion;
use App\Models\UsuarioInstitucional;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('aprueba una propuesta, registra el historial y la publica para visitantes y su solicitante', function (): void {
    $this->freezeTime();
    EstadoAccion::query()->firstOrCreate(['nombre' => EstadoAccionEnum::Aprobada->value]);
    $solicitante = UsuarioInstitucional::factory()->estudiante()->create();
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()
        ->pendienteDeRevision()
        ->for($solicitante, 'solicitante')
        ->create();
    $accion->historialEstados()->create([
        'idEstadoAccion' => $accion->idEstadoAccion,
        'idUsuarioResponsable' => $solicitante->getKey(),
        'fechaCambio' => now()->subMinute(),
        'motivo' => 'Registro inicial de la propuesta.',
    ]);
    $motivo = 'La propuesta cumple los criterios de sustentabilidad.';

    $this->actingAs($coordinadora)
        ->post(route('evaluacion.propuestas.dictaminar', $accion), [
            'estado' => EstadoAccionEnum::Aprobada->value,
            'motivo' => $motivo,
        ])
        ->assertRedirectToRoute('evaluacion.propuestas.detalle', $accion)
        ->assertSessionHas('status');

    $accion->refresh();
    expect($accion->estadoAccion->nombre)->toBe(EstadoAccionEnum::Aprobada);
    $this->assertDatabaseCount(HistorialEstadoAccion::class, 2);
    $this->assertDatabaseHas(HistorialEstadoAccion::class, [
        'idAccion' => $accion->getKey(),
        'idEstadoAccion' => $accion->idEstadoAccion,
        'idUsuarioResponsable' => $coordinadora->getKey(),
        'fechaCambio' => now()->toDateTimeString(),
        'motivo' => $motivo,
    ]);
    $detalle = $this->get(route('evaluacion.propuestas.detalle', $accion))
        ->assertOk()
        ->assertSeeInOrder(['Historial de estados', 'Pendiente de revisión', 'Aprobada', $motivo])
        ->assertSee($coordinadora->nombreCompleto);
    expect(substr_count($detalle->getContent(), 'Dictamen registrado. Estado de la propuesta: Aprobada.'))->toBe(1);

    auth()->logout();
    $this->assertGuest();
    $this->get(route('acciones.consultar'))->assertOk()->assertSee($accion->nombre);
    $this->get(route('acciones.detalle', $accion))->assertOk()->assertSee($accion->nombre);
    $this->actingAs($solicitante)
        ->get(route('acciones.mis-propuestas'))
        ->assertOk()
        ->assertSee($accion->nombre)
        ->assertSee('Aprobada');
});

it('registra solicitudes de correcciones y rechazos con su motivo sin publicarlos', function (EstadoAccionEnum $destino): void {
    EstadoAccion::query()->firstOrCreate(['nombre' => $destino->value]);
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->pendienteDeRevision()->create();
    $estadoOriginal = $accion->idEstadoAccion;
    $motivo = 'Es necesario revisar el alcance y los recursos solicitados.';

    $this->actingAs($coordinadora)
        ->post(route('evaluacion.propuestas.dictaminar', $accion), [
            'estado' => $destino->value,
            'motivo' => $motivo,
        ])
        ->assertRedirectToRoute('evaluacion.propuestas.detalle', $accion)
        ->assertSessionHas('status');

    $accion->refresh();
    expect($accion->estadoAccion->nombre)->toBe($destino);
    expect($accion->historialEstados->pluck('idEstadoAccion')->all())
        ->toBe([$estadoOriginal, $accion->idEstadoAccion]);
    $this->assertDatabaseHas(HistorialEstadoAccion::class, [
        'idAccion' => $accion->getKey(),
        'idEstadoAccion' => $accion->idEstadoAccion,
        'idUsuarioResponsable' => $coordinadora->getKey(),
        'motivo' => $motivo,
    ]);
    auth()->logout();
    $this->get(route('acciones.consultar'))->assertOk()->assertDontSee($accion->nombre);
    $this->get(route('acciones.detalle', $accion))->assertNotFound();
})->with([
    'solicitar correcciones' => EstadoAccionEnum::CorreccionesSolicitadas,
    'rechazar' => EstadoAccionEnum::Rechazada,
]);

it('impide dictaminar mientras el solicitante no reenvía sus correcciones', function (EstadoAccionEnum $destino): void {
    EstadoAccion::asegurar($destino);
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->pendienteDeRevision()->create();
    EstadoAccion::asegurar(EstadoAccionEnum::CorreccionesSolicitadas);
    $accion->dictaminar(EstadoAccionEnum::CorreccionesSolicitadas, $coordinadora, 'Detalla las actividades propuestas.');
    $datosOriginales = $accion->getAttributes();
    $historialOriginal = $accion->historialEstados()->get()->map->getAttributes()->all();

    $this->actingAs($coordinadora)
        ->from(route('evaluacion.propuestas.detalle', $accion))
        ->post(route('evaluacion.propuestas.dictaminar', $accion), [
            'estado' => $destino->value,
            'motivo' => 'Resultado de la revisión del expediente.',
        ])
        ->assertRedirectToRoute('evaluacion.propuestas.detalle', $accion)
        ->assertSessionHasErrors(['estado' => 'La transición de estado no está permitida.']);

    expect($accion->refresh()->getAttributes())->toBe($datosOriginales);
    expect($accion->historialEstados()->get()->map->getAttributes()->all())->toBe($historialOriginal);
})->with([
    'aprobar' => EstadoAccionEnum::Aprobada,
    'pedir nuevas correcciones' => EstadoAccionEnum::CorreccionesSolicitadas,
    'rechazar' => EstadoAccionEnum::Rechazada,
]);

it('exige un motivo para cada dictamen y conserva el estado y el historial cuando falta', function (EstadoAccionEnum $destino, ?string $motivo): void {
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->pendienteDeRevision()->create();
    $estadoOriginal = $accion->idEstadoAccion;

    $this->actingAs($coordinadora)
        ->from(route('evaluacion.propuestas.detalle', $accion))
        ->post(route('evaluacion.propuestas.dictaminar', $accion), [
            'estado' => $destino->value,
            'motivo' => $motivo,
        ])
        ->assertRedirectToRoute('evaluacion.propuestas.detalle', $accion)
        ->assertSessionHasErrors([
            'motivo' => 'El comentario o motivo es obligatorio para dictaminar la propuesta.',
        ]);

    $this->assertDatabaseHas(AccionSustentabilidad::class, [
        'idAccion' => $accion->getKey(),
        'idEstadoAccion' => $estadoOriginal,
    ]);
    $this->assertDatabaseCount(HistorialEstadoAccion::class, 0);
})->with([
    'aprobar sin motivo' => [EstadoAccionEnum::Aprobada, null],
    'correcciones sin motivo' => [EstadoAccionEnum::CorreccionesSolicitadas, null],
    'rechazar sin motivo' => [EstadoAccionEnum::Rechazada, null],
    'motivo vacío' => [EstadoAccionEnum::Aprobada, ''],
    'motivo de espacios' => [EstadoAccionEnum::Aprobada, '   '],
]);

it('rechaza decisiones ausentes o ajenas al dictamen sin alterar la propuesta', function (?string $destino, string $mensaje): void {
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->pendienteDeRevision()->create();
    $estadoOriginal = $accion->idEstadoAccion;

    $this->actingAs($coordinadora)
        ->from(route('evaluacion.propuestas.detalle', $accion))
        ->post(route('evaluacion.propuestas.dictaminar', $accion), [
            'estado' => $destino,
            'motivo' => 'Motivo del dictamen.',
        ])
        ->assertRedirectToRoute('evaluacion.propuestas.detalle', $accion)
        ->assertSessionHasErrors(['estado' => $mensaje]);

    $this->assertDatabaseHas(AccionSustentabilidad::class, [
        'idAccion' => $accion->getKey(),
        'idEstadoAccion' => $estadoOriginal,
    ]);
    $this->assertDatabaseCount(HistorialEstadoAccion::class, 0);
})->with([
    'sin decisión' => [null, 'Selecciona el dictamen de la propuesta.'],
    'estado no dictaminable' => [EstadoAccionEnum::EnEjecucion->value, 'El dictamen debe ser aprobar, solicitar correcciones o rechazar.'],
    'regreso a pendiente' => [EstadoAccionEnum::PendienteDeRevision->value, 'El dictamen debe ser aprobar, solicitar correcciones o rechazar.'],
    'valor desconocido' => ['Publicar', 'El dictamen debe ser aprobar, solicitar correcciones o rechazar.'],
]);

it('impide dictaminar a estudiantes, maestros y directores', function (RolSistemaEnum $rol): void {
    $usuario = UsuarioInstitucional::factory()->conRol($rol)->create();
    $accion = AccionSustentabilidad::factory()->pendienteDeRevision()->create();
    $estadoOriginal = $accion->idEstadoAccion;

    $this->actingAs($usuario)
        ->post(route('evaluacion.propuestas.dictaminar', $accion), [
            'estado' => EstadoAccionEnum::Aprobada->value,
            'motivo' => 'Intento de dictamen sin autorización.',
        ])
        ->assertForbidden();

    $this->assertDatabaseHas(AccionSustentabilidad::class, [
        'idAccion' => $accion->getKey(),
        'idEstadoAccion' => $estadoOriginal,
    ]);
    $this->assertDatabaseCount(HistorialEstadoAccion::class, 0);
})->with([
    'estudiante' => RolSistemaEnum::Estudiante,
    'maestro' => RolSistemaEnum::Maestro,
    'director' => RolSistemaEnum::Director,
]);

it('impide dictaminar a visitantes', function (): void {
    $accion = AccionSustentabilidad::factory()->pendienteDeRevision()->create();
    $estadoOriginal = $accion->idEstadoAccion;

    $this->post(route('evaluacion.propuestas.dictaminar', $accion), [
        'estado' => EstadoAccionEnum::Aprobada->value,
        'motivo' => 'Intento de dictamen de un visitante.',
    ])->assertForbidden();

    $this->assertDatabaseHas(AccionSustentabilidad::class, [
        'idAccion' => $accion->getKey(),
        'idEstadoAccion' => $estadoOriginal,
    ]);
    $this->assertDatabaseCount(HistorialEstadoAccion::class, 0);
});

it('rechaza el dictamen de propuestas que ya no están en un estado evaluable', function (EstadoAccionEnum $origen): void {
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->enEstado($origen)->create();
    $estadoOriginal = $accion->idEstadoAccion;

    $this->actingAs($coordinadora)
        ->from(route('evaluacion.propuestas.detalle', $accion))
        ->post(route('evaluacion.propuestas.dictaminar', $accion), [
            'estado' => EstadoAccionEnum::Rechazada->value,
            'motivo' => 'Este dictamen no debe registrarse.',
        ])
        ->assertRedirectToRoute('evaluacion.propuestas.detalle', $accion)
        ->assertSessionHasErrors('estado');

    $this->assertDatabaseHas(AccionSustentabilidad::class, [
        'idAccion' => $accion->getKey(),
        'idEstadoAccion' => $estadoOriginal,
    ]);
    $this->assertDatabaseCount(HistorialEstadoAccion::class, 0);
    $this->get(route('evaluacion.propuestas.detalle', $accion))
        ->assertOk()
        ->assertDontSee('name="estado"', false);
})->with([
    'aprobada' => EstadoAccionEnum::Aprobada,
    'rechazada' => EstadoAccionEnum::Rechazada,
    'en ejecución' => EstadoAccionEnum::EnEjecucion,
    'finalizada' => EstadoAccionEnum::Finalizada,
]);

it('valida el rol también cuando el dictamen se ejecuta directamente en el dominio', function (): void {
    $estudiante = UsuarioInstitucional::factory()->estudiante()->create();
    $accion = AccionSustentabilidad::factory()->pendienteDeRevision()->create();
    $estadoOriginal = $accion->idEstadoAccion;

    expect(fn () => $accion->dictaminar(EstadoAccionEnum::Aprobada, $estudiante, 'Intento directo.'))
        ->toThrow(DomainException::class);

    $this->assertDatabaseHas(AccionSustentabilidad::class, [
        'idAccion' => $accion->getKey(),
        'idEstadoAccion' => $estadoOriginal,
    ]);
    $this->assertDatabaseCount(HistorialEstadoAccion::class, 0);
});

it('consulta el estado persistido antes de dictaminar una instancia desactualizada', function (EstadoAccionEnum $primerDictamen): void {
    EstadoAccion::asegurar($primerDictamen);
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->pendienteDeRevision()->create();
    $otraInstancia = AccionSustentabilidad::query()->findOrFail($accion->getKey());
    $otraInstancia->dictaminar($primerDictamen, $coordinadora, 'Primer dictamen registrado.');
    $numeroDeCambios = $accion->historialEstados()->count();

    expect(fn () => $accion->dictaminar(EstadoAccionEnum::Rechazada, $coordinadora, 'Revisión desactualizada.'))
        ->toThrow(DomainException::class);

    expect($accion->fresh()->estadoAccion->nombre)->toBe($primerDictamen);
    $this->assertDatabaseCount(HistorialEstadoAccion::class, $numeroDeCambios);
    $this->assertDatabaseMissing(HistorialEstadoAccion::class, [
        'idAccion' => $accion->getKey(),
        'motivo' => 'Revisión desactualizada.',
    ]);
})->with([
    'ya aprobada' => EstadoAccionEnum::Aprobada,
    'en espera de correcciones' => EstadoAccionEnum::CorreccionesSolicitadas,
]);

it('rechaza un motivo que no es texto sin alterar la propuesta ni su historial', function (): void {
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->pendienteDeRevision()->create();
    $estadoOriginal = $accion->idEstadoAccion;

    $this->actingAs($coordinadora)
        ->from(route('evaluacion.propuestas.detalle', $accion))
        ->post(route('evaluacion.propuestas.dictaminar', $accion), [
            'estado' => EstadoAccionEnum::Aprobada->value,
            'motivo' => ['Comentario no válido'],
        ])
        ->assertRedirectToRoute('evaluacion.propuestas.detalle', $accion)
        ->assertSessionHasErrors(['motivo' => 'El comentario o motivo debe ser texto.']);

    $this->assertDatabaseHas(AccionSustentabilidad::class, [
        'idAccion' => $accion->getKey(),
        'idEstadoAccion' => $estadoOriginal,
    ]);
    $this->assertDatabaseCount(HistorialEstadoAccion::class, 0);
});

it('exige el motivo también cuando se dictamina directamente en el dominio', function (): void {
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->pendienteDeRevision()->create();
    $estadoOriginal = $accion->idEstadoAccion;

    expect(fn () => $accion->dictaminar(EstadoAccionEnum::Aprobada, $coordinadora, '   '))
        ->toThrow(DomainException::class, 'El motivo es obligatorio para dictaminar una propuesta.');

    $this->assertDatabaseHas(AccionSustentabilidad::class, [
        'idAccion' => $accion->getKey(),
        'idEstadoAccion' => $estadoOriginal,
    ]);
    $this->assertDatabaseCount(HistorialEstadoAccion::class, 0);
});

it('revierte todo el dictamen cuando falla el registro del historial', function (): void {
    EstadoAccion::query()->firstOrCreate(['nombre' => EstadoAccionEnum::Aprobada->value]);
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->pendienteDeRevision()->create();
    $estadoOriginal = $accion->idEstadoAccion;
    $dispatcherOriginal = HistorialEstadoAccion::getEventDispatcher();
    HistorialEstadoAccion::setEventDispatcher(clone $dispatcherOriginal);
    $intentosDeRegistro = 0;
    HistorialEstadoAccion::creating(function () use (&$intentosDeRegistro): void {
        if (++$intentosDeRegistro === 2) {
            throw new RuntimeException('No se pudo guardar el dictamen.');
        }
    });

    try {
        expect(fn () => $accion->dictaminar(EstadoAccionEnum::Aprobada, $coordinadora, 'Dictamen que debe revertirse.'))
            ->toThrow(RuntimeException::class, 'No se pudo guardar el dictamen.');
    } finally {
        HistorialEstadoAccion::setEventDispatcher($dispatcherOriginal);
    }

    $this->assertDatabaseHas(AccionSustentabilidad::class, [
        'idAccion' => $accion->getKey(),
        'idEstadoAccion' => $estadoOriginal,
    ]);
    $this->assertDatabaseCount(HistorialEstadoAccion::class, 0);
});
