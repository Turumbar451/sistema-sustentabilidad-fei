<?php

declare(strict_types=1);

use App\Actions\AccionSustentabilidad\IncorporarEvidencias;
use App\Enums\EstadoAccionEnum;
use App\Enums\RolSistemaEnum;
use App\Models\AccionSustentabilidad;
use App\Models\EstadoAccion;
use App\Models\Evidencia;
use App\Models\HistorialEstadoAccion;
use App\Models\Participacion;
use App\Models\UsuarioInstitucional;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use League\Flysystem\UnableToCreateDirectory;

uses(LazilyRefreshDatabase::class);

it('incorpora evidencias a la acción existente y la finaliza conservando sus datos e inscripciones', function () {
    $this->travelTo('2026-12-10 12:00:00');
    $disco = Storage::fake('public');
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->aprobada()->create([
        'folio' => 'FEI-ORIGINAL',
        'fechaRegistro' => '2026-11-01 10:00:00',
        'fechaInicio' => '2026-12-01',
        'fechaTermino' => '2026-12-02',
        'numeroParticipantes' => 12,
    ]);
    $accion->historialEstados()->create([
        'idEstadoAccion' => $accion->idEstadoAccion,
        'idUsuarioResponsable' => $coordinadora->getKey(),
        'fechaCambio' => '2026-11-01 10:00:00',
        'motivo' => 'Aprobación inicial.',
    ]);
    $rutaAnterior = 'evidencias/'.$accion->getKey().'/anterior.pdf';
    $disco->put($rutaAnterior, 'Evidencia anterior.');
    $anterior = Evidencia::factory()->create([
        'idAccion' => $accion->getKey(),
        'ubicacionArchivo' => $rutaAnterior,
        'descripcion' => 'Descripción anterior.',
    ]);
    Participacion::factory()->create(['idAccion' => $accion->getKey()]);

    $resultado = (new IncorporarEvidencias)->ejecutar($accion, [
        2 => UploadedFile::fake()->create('informe.pdf', 10, 'application/pdf'),
        7 => UploadedFile::fake()->image('jornada.jpg'),
    ], $coordinadora, [
        'numeroParticipantes' => '0',
        'descripcionesEvidencias' => [2 => 'Informe final de la actividad.', 7 => null],
    ]);

    expect($resultado->getKey())->toBe($accion->getKey());
    expect($resultado->estadoAccion->nombre)->toBe(EstadoAccionEnum::Finalizada);
    expect($resultado->numeroParticipantes)->toBe(0);
    $this->assertDatabaseCount('AccionSustentabilidad', 1);
    $this->assertDatabaseHas('AccionSustentabilidad', [
        'idAccion' => $accion->getKey(),
        'folio' => 'FEI-ORIGINAL',
        'fechaRegistro' => '2026-11-01 10:00:00',
        'fechaInicio' => '2026-12-01',
        'fechaTermino' => '2026-12-02',
        'idUsuarioSolicitante' => $accion->idUsuarioSolicitante,
        'numeroParticipantes' => 0,
    ]);
    $this->assertDatabaseCount('Participacion', 1);
    $this->assertDatabaseCount('Evidencia', 3);
    $this->assertDatabaseCount('HistorialEstadoAccion', 2);
    $this->assertDatabaseHas('HistorialEstadoAccion', [
        'idAccion' => $accion->getKey(),
        'idEstadoAccion' => $resultado->idEstadoAccion,
        'idUsuarioResponsable' => $coordinadora->getKey(),
        'fechaCambio' => '2026-12-10 12:00:00',
        'motivo' => 'Incorporación de evidencias y cierre de la acción por la Coordinadora de Sustentabilidad.',
    ]);
    expect($anterior->refresh()->descripcion)->toBe('Descripción anterior.');
    expect($disco->get($rutaAnterior))->toBe('Evidencia anterior.');
    foreach ($resultado->evidencias->where('idEvidencia', '!=', $anterior->getKey()) as $evidencia) {
        expect($evidencia->idUsuarioCarga)->toBe($coordinadora->getKey());
        expect($evidencia->fechaCarga->format('Y-m-d H:i:s'))->toBe('2026-12-10 12:00:00');
        expect($evidencia->descripcion)->toBe($evidencia->nombreArchivo === 'informe.pdf' ? 'Informe final de la actividad.' : null);
        $disco->assertExists($evidencia->ubicacionArchivo);
    }
});

it('conserva el total anterior cuando no se captura uno nuevo y admite evidencias sin descripción', function (array $datos) {
    $disco = Storage::fake('public');
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->aprobada()->create(['numeroParticipantes' => 12]);

    $resultado = (new IncorporarEvidencias)->ejecutar($accion, [
        UploadedFile::fake()->create('informe.pdf', 10, 'application/pdf'),
    ], $coordinadora, $datos);

    expect($resultado->numeroParticipantes)->toBe(12);
    expect($resultado->evidencias->sole()->descripcion)->toBeNull();
    $this->assertDatabaseHas('AccionSustentabilidad', ['idAccion' => $accion->getKey(), 'numeroParticipantes' => 12]);
    $disco->assertExists($resultado->evidencias->sole()->ubicacionArchivo);
})->with([
    'total omitido' => [[]],
    'total nulo' => [['numeroParticipantes' => null]],
]);

it('rechaza el cierre por usuarios que no son coordinadora sin guardar evidencias', function (?RolSistemaEnum $rol) {
    $disco = Storage::fake('public');
    $usuario = UsuarioInstitucional::factory()->create();
    if ($rol !== null) {
        $usuario->asignarRol($rol);
    }
    $accion = AccionSustentabilidad::factory()->aprobada()->create(['numeroParticipantes' => 12]);

    expect(fn () => (new IncorporarEvidencias)->ejecutar($accion, [
        UploadedFile::fake()->create('informe.pdf', 10, 'application/pdf'),
    ], $usuario, ['numeroParticipantes' => 25]))
        ->toThrow(AuthorizationException::class, 'Solo la coordinadora de sustentabilidad puede incorporar evidencias y finalizar acciones.');

    expect($accion->refresh()->estadoAccion->nombre)->toBe(EstadoAccionEnum::Aprobada);
    expect($accion->numeroParticipantes)->toBe(12);
    $this->assertDatabaseCount('Evidencia', 0);
    $this->assertDatabaseCount('HistorialEstadoAccion', 0);
    $disco->assertEmpty();
})->with([RolSistemaEnum::Estudiante, RolSistemaEnum::Maestro, RolSistemaEnum::Director, null]);

it('comprueba el estado persistido y rechaza cerrar una acción que ya no está aprobada', function (EstadoAccionEnum $estado) {
    $disco = Storage::fake('public');
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->aprobada()->create(['numeroParticipantes' => 12]);
    $accion->load('estadoAccion');
    AccionSustentabilidad::query()->whereKey($accion->getKey())->update(['idEstadoAccion' => EstadoAccion::idPara($estado)]);

    expect(fn () => (new IncorporarEvidencias)->ejecutar($accion, [
        UploadedFile::fake()->create('informe.pdf', 10, 'application/pdf'),
    ], $coordinadora, ['numeroParticipantes' => 25]))
        ->toThrow(DomainException::class, 'La transición de estado no está permitida.');

    expect($accion->refresh()->estadoAccion->nombre)->toBe($estado);
    expect($accion->numeroParticipantes)->toBe(12);
    $this->assertDatabaseCount('Evidencia', 0);
    $this->assertDatabaseCount('HistorialEstadoAccion', 0);
    $disco->assertEmpty();
})->with([
    EstadoAccionEnum::PendienteDeRevision,
    EstadoAccionEnum::CorreccionesSolicitadas,
    EstadoAccionEnum::Rechazada,
    EstadoAccionEnum::Cancelada,
    EstadoAccionEnum::EnEjecucion,
    EstadoAccionEnum::Finalizada,
]);

it('rechaza datos y archivos inválidos antes de finalizar la acción', function (string $caso, string $campo, mixed $valor, string $mensaje) {
    $disco = Storage::fake('public');
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->aprobada()->create(['numeroParticipantes' => 12]);
    $archivos = match ($caso) {
        'sin archivos' => [],
        'tipo inválido' => [UploadedFile::fake()->create('programa.exe', 10, 'application/x-msdownload')],
        'tamaño excesivo' => [UploadedFile::fake()->create('informe.pdf', 5121, 'application/pdf')],
        default => [UploadedFile::fake()->create('informe.pdf', 10, 'application/pdf')],
    };
    $datos = $campo === 'evidencias' ? [] : [$campo => $valor];

    expect(fn () => (new IncorporarEvidencias)->ejecutar($accion, $archivos, $coordinadora, $datos))
        ->toThrow(ValidationException::class, $mensaje);

    expect($accion->refresh()->estadoAccion->nombre)->toBe(EstadoAccionEnum::Aprobada);
    expect($accion->numeroParticipantes)->toBe(12);
    $this->assertDatabaseCount('Evidencia', 0);
    $this->assertDatabaseCount('HistorialEstadoAccion', 0);
    $disco->assertEmpty();
})->with([
    'sin archivos' => ['sin archivos', 'evidencias', null, 'Adjunta al menos una evidencia para finalizar la acción.'],
    'tipo inválido' => ['tipo inválido', 'evidencias', null, 'Las evidencias solo pueden ser archivos PDF, JPG o PNG.'],
    'tamaño excesivo' => ['tamaño excesivo', 'evidencias', null, 'Cada evidencia puede pesar como máximo 5 MB.'],
    'asistentes negativos' => ['datos', 'numeroParticipantes', -1, 'El número de participantes debe ser mayor o igual a cero.'],
    'asistentes decimales' => ['datos', 'numeroParticipantes', 1.5, 'El número de participantes debe ser un entero.'],
    'asistentes fuera de rango' => ['datos', 'numeroParticipantes', 4294967296, 'El número de participantes no puede superar los 4294967295 asistentes.'],
    'descripciones inválidas' => ['datos', 'descripcionesEvidencias', [['incorrecta']], 'La descripción de cada evidencia debe ser un texto.'],
    'descripción extensa' => ['datos', 'descripcionesEvidencias', [str_repeat('D', 1201)], 'La descripción de cada evidencia no puede superar los 1200 caracteres.'],
]);

it('conserva el registro existente si no se puede escribir una evidencia', function () {
    $disco = Storage::fake('public');
    $disco->put('evidencias', 'Archivo previo que impide crear la carpeta.');
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->aprobada()->create(['numeroParticipantes' => 12]);

    expect(fn () => (new IncorporarEvidencias)->ejecutar($accion, [
        UploadedFile::fake()->create('informe.pdf', 10, 'application/pdf'),
    ], $coordinadora, ['numeroParticipantes' => 25]))->toThrow(UnableToCreateDirectory::class);

    expect($accion->refresh()->estadoAccion->nombre)->toBe(EstadoAccionEnum::Aprobada);
    expect($accion->numeroParticipantes)->toBe(12);
    $this->assertDatabaseCount('Evidencia', 0);
    $this->assertDatabaseCount('HistorialEstadoAccion', 0);
    expect($disco->get('evidencias'))->toBe('Archivo previo que impide crear la carpeta.');
});

it('revierte el cierre y elimina solo archivos nuevos si falla una evidencia o el historial', function (string $fallo) {
    $disco = Storage::fake('public');
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->aprobada()->create(['numeroParticipantes' => 12]);
    $rutaAnterior = 'evidencias/'.$accion->getKey().'/anterior.pdf';
    $disco->put($rutaAnterior, 'Evidencia anterior.');
    Evidencia::factory()->create(['idAccion' => $accion->getKey(), 'ubicacionArchivo' => $rutaAnterior]);
    $accion->historialEstados()->create([
        'idEstadoAccion' => $accion->idEstadoAccion,
        'idUsuarioResponsable' => $coordinadora->getKey(),
        'fechaCambio' => now(),
        'motivo' => 'Aprobación inicial.',
    ]);
    $eventosOriginales = Evidencia::getEventDispatcher();
    Evidencia::setEventDispatcher(clone $eventosOriginales);
    $evidenciasCreadas = 0;
    Evidencia::creating(function () use (&$evidenciasCreadas, $fallo): void {
        $evidenciasCreadas++;
        if ($fallo === 'evidencia' && $evidenciasCreadas === 2) {
            throw new RuntimeException('Fallo simulado durante el cierre.');
        }
    });
    HistorialEstadoAccion::creating(function () use ($fallo): void {
        if ($fallo === 'historial') {
            throw new RuntimeException('Fallo simulado durante el cierre.');
        }
    });

    try {
        expect(fn () => (new IncorporarEvidencias)->ejecutar($accion, [
            UploadedFile::fake()->create('primera.pdf', 10, 'application/pdf'),
            UploadedFile::fake()->create('segunda.pdf', 10, 'application/pdf'),
        ], $coordinadora, ['numeroParticipantes' => 25]))
            ->toThrow(RuntimeException::class, 'Fallo simulado durante el cierre.');
    } finally {
        Evidencia::setEventDispatcher($eventosOriginales);
    }

    expect($accion->refresh()->estadoAccion->nombre)->toBe(EstadoAccionEnum::Aprobada);
    expect($accion->numeroParticipantes)->toBe(12);
    $this->assertDatabaseCount('AccionSustentabilidad', 1);
    $this->assertDatabaseCount('Evidencia', 1);
    $this->assertDatabaseCount('HistorialEstadoAccion', 1);
    expect($disco->allFiles())->toBe([$rutaAnterior]);
    expect($disco->get($rutaAnterior))->toBe('Evidencia anterior.');
})->with(['evidencia', 'historial']);

it('mantiene el dictamen de propuestas separado del cierre con evidencias', function () {
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->aprobada()->create();

    expect(fn () => $accion->dictaminar(EstadoAccionEnum::Finalizada, $coordinadora, 'No es una carga de evidencias.'))
        ->toThrow(DomainException::class, 'La transición de estado no está permitida.');

    expect($accion->refresh()->estadoAccion->nombre)->toBe(EstadoAccionEnum::Aprobada);
    $this->assertDatabaseCount('HistorialEstadoAccion', 0);
});
