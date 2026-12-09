<?php

declare(strict_types=1);

use App\Enums\EstadoAccionEnum;
use App\Enums\RolSistemaEnum;
use App\Models\AccionSustentabilidad;
use App\Models\EstadoAccion;
use App\Models\UsuarioInstitucional;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-08 10:00:00');
});

dataset('roles solicitantes para editar propuestas', [
    'estudiante' => [RolSistemaEnum::Estudiante],
    'maestro' => [RolSistemaEnum::Maestro],
]);

dataset('estados editables de propuestas', [
    'pendiente de revisión' => [EstadoAccionEnum::PendienteDeRevision],
    'correcciones solicitadas' => [EstadoAccionEnum::CorreccionesSolicitadas],
]);

dataset('rutas de edición de propuestas', [
    'formulario GET' => ['get', 'acciones.editar'],
    'actualización PUT' => ['put', 'acciones.actualizar'],
]);

function datosEdicionPropuesta(AccionSustentabilidad $accion, array $cambios = []): array
{
    return array_replace([
        'nombre' => 'Jornada de recuperación de áreas verdes',
        'descripcion' => 'Recuperar áreas verdes de la facultad con participación estudiantil.',
        'idEjeTrabajo' => $accion->idEjeTrabajo,
        'modalidad' => 'Híbrida',
        'formaTrabajo' => 'Equipo conformado',
        'fechaInicio' => '2027-02-10',
        'fechaTermino' => '2027-02-12',
        'requerimientos' => 'Herramientas de jardinería y guantes.',
    ], $cambios);
}

it('precarga el formulario y muestra el enlace de edición al dueño en estados editables', function (RolSistemaEnum $rol, EstadoAccionEnum $estado): void {
    $solicitante = UsuarioInstitucional::factory()->conRol($rol)->create();
    $accion = AccionSustentabilidad::factory()->enEstado($estado)
        ->for($solicitante, 'solicitante')->create();

    $this->actingAs($solicitante)->get(route('acciones.editar', $accion))
        ->assertOk()
        ->assertViewIs('accion-sustentabilidad.editar')
        ->assertSee($accion->nombre)
        ->assertSee($accion->descripcion)
        ->assertSee($accion->fechaInicio->format('Y-m-d'))
        ->assertSee($accion->fechaTermino->format('Y-m-d'))
        ->assertSee(route('acciones.actualizar', $accion), false);

    $this->get(route('acciones.mis-propuestas.detalle', $accion))
        ->assertOk()
        ->assertSee(route('acciones.editar', $accion), false);
})->with('roles solicitantes para editar propuestas')->with('estados editables de propuestas');

it('actualiza una propuesta pendiente conservando su estado y todo su historial', function (RolSistemaEnum $rol): void {
    $solicitante = UsuarioInstitucional::factory()->conRol($rol)->create();
    $accion = AccionSustentabilidad::factory()->pendienteDeRevision()
        ->for($solicitante, 'solicitante')->create();
    $historial = $accion->historialEstados()->create([
        'idEstadoAccion' => $accion->idEstadoAccion,
        'idUsuarioResponsable' => $solicitante->getKey(),
        'fechaCambio' => '2026-11-01 10:00:00',
        'motivo' => 'Registro inicial de la propuesta.',
    ]);
    $historialPrevio = $historial->getAttributes();
    $datos = datosEdicionPropuesta($accion);

    $this->actingAs($solicitante)->put(route('acciones.actualizar', $accion), $datos)
        ->assertRedirect(route('acciones.mis-propuestas.detalle', $accion))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('AccionSustentabilidad', [
        'idAccion' => $accion->getKey(),
        'nombre' => $datos['nombre'],
        'descripcion' => $datos['descripcion'],
        'modalidad' => 'Híbrida',
        'formaTrabajo' => 'Equipo conformado',
        'requerimientos' => $datos['requerimientos'],
        'idEstadoAccion' => $accion->idEstadoAccion,
    ]);
    expect($accion->refresh()->fechaInicio->format('Y-m-d'))->toBe('2027-02-10');
    expect($accion->fechaTermino->format('Y-m-d'))->toBe('2027-02-12');
    expect($accion->historialEstados()->count())->toBe(1);
    expect($historial->refresh()->getAttributes())->toEqual($historialPrevio);
})->with('roles solicitantes para editar propuestas');

it('bloquea fechas pasadas al editar o reenviar sin modificar la propuesta', function (RolSistemaEnum $rol, EstadoAccionEnum $estado): void {
    Storage::fake('public');
    $solicitante = UsuarioInstitucional::factory()->conRol($rol)->create();
    $accion = AccionSustentabilidad::factory()->enEstado($estado)
        ->for($solicitante, 'solicitante')->create();
    $datosPrevios = $accion->refresh()->getAttributes();
    $datos = datosEdicionPropuesta($accion, [
        'fechaInicio' => '2026-12-07',
        'fechaTermino' => '2026-12-10',
    ]);

    $respuesta = $this->actingAs($solicitante)->get(route('acciones.editar', $accion))
        ->assertOk()
        ->assertSee('Selecciona hoy o una fecha posterior.');
    $documento = new DOMDocument;
    $documento->loadHTML('<?xml encoding="UTF-8">'.$respuesta->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    expect($documento->getElementById('fechaInicio')->getAttribute('min'))->toBe('2026-12-08');
    expect($documento->getElementById('fechaTermino')->getAttribute('min'))->toBe('2026-12-08');

    $this->from(route('acciones.editar', $accion))
        ->put(route('acciones.actualizar', $accion), $datos)
        ->assertRedirect(route('acciones.editar', $accion))
        ->assertSessionHasErrors(['fechaInicio' => 'La fecha de inicio debe ser hoy o una fecha posterior.']);

    expect($accion->refresh()->getAttributes())->toEqual($datosPrevios);
    $this->assertDatabaseCount('HistorialEstadoAccion', 0);
    $this->assertDatabaseCount('Evidencia', 0);
    Storage::disk('public')->assertEmpty();
})->with('roles solicitantes para editar propuestas')->with('estados editables de propuestas');

it('reenvía las correcciones a revisión sin alterar dictámenes anteriores y aparece pendiente en la bandeja', function (RolSistemaEnum $rol): void {
    $solicitante = UsuarioInstitucional::factory()->conRol($rol)->create();
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->pendienteDeRevision()
        ->for($solicitante, 'solicitante')->create();
    EstadoAccion::asegurar(EstadoAccionEnum::CorreccionesSolicitadas);
    $accion->dictaminar(EstadoAccionEnum::CorreccionesSolicitadas, $coordinadora, 'Detalla los recursos necesarios.');
    $accion->actualizarPropuesta(datosEdicionPropuesta($accion), [], $solicitante);
    $observaciones = 'Ajusta el cronograma <script>alert("evaluación")</script>.';
    $accion->dictaminar(EstadoAccionEnum::CorreccionesSolicitadas, $coordinadora, $observaciones);
    $historialPrevio = $accion->historialEstados()->get()->map->getAttributes()->all();

    $this->actingAs($solicitante)->get(route('acciones.editar', $accion))
        ->assertOk()
        ->assertSee($observaciones)
        ->assertDontSee($observaciones, false);

    $this->put(route('acciones.actualizar', $accion), datosEdicionPropuesta($accion))
        ->assertRedirect(route('acciones.mis-propuestas.detalle', $accion))
        ->assertSessionHasNoErrors();

    $accion->refresh();
    expect($accion->estadoAccion->nombre)->toBe(EstadoAccionEnum::PendienteDeRevision);
    expect($accion->historialEstados()->count())->toBe(count($historialPrevio) + 1);
    expect($accion->historialEstados()->whereIn('idHistorial', array_column($historialPrevio, 'idHistorial'))
        ->get()->map->getAttributes()->all())->toBe($historialPrevio);
    $this->assertDatabaseHas('HistorialEstadoAccion', [
        'idAccion' => $accion->getKey(),
        'idEstadoAccion' => $accion->idEstadoAccion,
        'idUsuarioResponsable' => $solicitante->getKey(),
    ]);

    $this->actingAs($coordinadora)->get(route('evaluacion.propuestas.index'))
        ->assertOk()
        ->assertSee($accion->folio)
        ->assertSee('Jornada de recuperación de áreas verdes')
        ->assertSee(EstadoAccionEnum::PendienteDeRevision->etiqueta());
})->with('roles solicitantes para editar propuestas');

it('responde 403 a otro estudiante o maestro sin modificar la propuesta', function (RolSistemaEnum $rol, EstadoAccionEnum $estado, string $metodo, string $ruta): void {
    $solicitante = UsuarioInstitucional::factory()->estudiante()->create();
    $intruso = UsuarioInstitucional::factory()->conRol($rol)->create();
    $accion = AccionSustentabilidad::factory()->enEstado($estado)
        ->for($solicitante, 'solicitante')->create();
    $datosPrevios = $accion->refresh()->getAttributes();

    $this->actingAs($intruso)->{$metodo}(route($ruta, $accion), [])->assertForbidden();

    expect($accion->refresh()->getAttributes())->toEqual($datosPrevios);
    expect($accion->historialEstados()->count())->toBe(0);
})->with('roles solicitantes para editar propuestas')
    ->with('estados editables de propuestas')->with('rutas de edición de propuestas');

it('responde 403 al dueño cuando la propuesta fue dictaminada o avanzó de estado', function (EstadoAccionEnum $estado, string $metodo, string $ruta): void {
    $solicitante = UsuarioInstitucional::factory()->estudiante()->create();
    $accion = AccionSustentabilidad::factory()->enEstado($estado)
        ->for($solicitante, 'solicitante')->create();
    $datosPrevios = $accion->refresh()->getAttributes();

    $this->actingAs($solicitante)->{$metodo}(route($ruta, $accion), [])->assertForbidden();

    expect($accion->refresh()->getAttributes())->toEqual($datosPrevios);
    expect($accion->historialEstados()->count())->toBe(0);
})->with([
    'aprobada' => [EstadoAccionEnum::Aprobada],
    'rechazada' => [EstadoAccionEnum::Rechazada],
    'en ejecución' => [EstadoAccionEnum::EnEjecucion],
    'finalizada' => [EstadoAccionEnum::Finalizada],
])->with('rutas de edición de propuestas');

it('oculta el enlace de edición en el detalle de propuestas que ya no son editables', function (EstadoAccionEnum $estado): void {
    $solicitante = UsuarioInstitucional::factory()->estudiante()->create();
    $accion = AccionSustentabilidad::factory()->enEstado($estado)
        ->for($solicitante, 'solicitante')->create();

    $this->actingAs($solicitante)->get(route('acciones.mis-propuestas.detalle', $accion))
        ->assertOk()
        ->assertDontSee(route('acciones.editar', $accion), false);
})->with([
    'aprobada' => [EstadoAccionEnum::Aprobada],
    'rechazada' => [EstadoAccionEnum::Rechazada],
]);

it('exige los campos obligatorios y conserva la propuesta cuando la actualización es inválida', function (): void {
    $solicitante = UsuarioInstitucional::factory()->estudiante()->create();
    $accion = AccionSustentabilidad::factory()->correccionesSolicitadas()
        ->for($solicitante, 'solicitante')->create();
    $datosPrevios = $accion->refresh()->getAttributes();

    $this->actingAs($solicitante)->from(route('acciones.editar', $accion))
        ->put(route('acciones.actualizar', $accion), [])
        ->assertRedirect(route('acciones.editar', $accion))
        ->assertSessionHasErrors([
            'nombre' => 'Escribe el nombre de la propuesta.',
            'descripcion' => 'Describe la propuesta.',
            'idEjeTrabajo' => 'Selecciona un eje de trabajo.',
            'modalidad' => 'Selecciona la modalidad.',
            'formaTrabajo' => 'Selecciona la forma de trabajo.',
            'fechaInicio' => 'Indica la fecha de inicio.',
            'fechaTermino' => 'Indica la fecha de término.',
        ]);

    expect($accion->refresh()->getAttributes())->toEqual($datosPrevios);
    expect($accion->historialEstados()->count())->toBe(0);
});

it('aplica las reglas homologadas de captura al actualizar', function (array $cambios, string $campo, string $mensaje): void {
    $solicitante = UsuarioInstitucional::factory()->estudiante()->create();
    $accion = AccionSustentabilidad::factory()->pendienteDeRevision()
        ->for($solicitante, 'solicitante')->create();
    $datosPrevios = $accion->refresh()->getAttributes();

    $this->actingAs($solicitante)->from(route('acciones.editar', $accion))
        ->put(route('acciones.actualizar', $accion), datosEdicionPropuesta($accion, $cambios))
        ->assertRedirect(route('acciones.editar', $accion))
        ->assertSessionHasErrors([$campo => $mensaje]);

    expect($accion->refresh()->getAttributes())->toEqual($datosPrevios);
    expect($accion->historialEstados()->count())->toBe(0);
})->with([
    'nombre demasiado largo' => [['nombre' => str_repeat('a', 201)], 'nombre', 'El nombre no puede superar los 200 caracteres.'],
    'descripción demasiado larga' => [['descripcion' => str_repeat('a', 1201)], 'descripcion', 'La descripción no puede superar los 1200 caracteres.'],
    'eje inexistente' => [['idEjeTrabajo' => 999999], 'idEjeTrabajo', 'El eje de trabajo seleccionado no existe.'],
    'modalidad inválida' => [['modalidad' => 'Mixta'], 'modalidad', 'Selecciona Presencial, Virtual o Híbrida como modalidad.'],
    'forma de trabajo inválida' => [['formaTrabajo' => 'Grupal'], 'formaTrabajo', 'Selecciona Individual o Equipo conformado como forma de trabajo.'],
    'fecha de término anterior al inicio' => [['fechaTermino' => '2027-02-09'], 'fechaTermino', 'La fecha de término debe ser igual o posterior a la fecha de inicio.'],
    'requerimientos demasiado largos' => [['requerimientos' => str_repeat('a', 601)], 'requerimientos', 'Los requerimientos no pueden superar los 600 caracteres.'],
]);

it('añade nuevas evidencias y conserva los archivos y registros anteriores', function (): void {
    Storage::fake('public');
    $solicitante = UsuarioInstitucional::factory()->estudiante()->create();
    $accion = AccionSustentabilidad::factory()->pendienteDeRevision()
        ->for($solicitante, 'solicitante')->create();
    Storage::disk('public')->put('evidencias/original.pdf', '%PDF-1.4 evidencia original');
    $evidencia = $accion->evidencias()->create([
        'nombreArchivo' => 'original.pdf',
        'ubicacionArchivo' => 'evidencias/original.pdf',
        'tipoArchivo' => 'application/pdf',
        'fechaCarga' => now(),
        'idUsuarioCarga' => $solicitante->getKey(),
    ]);
    $evidenciaPrevia = $evidencia->refresh()->getAttributes();
    $datos = datosEdicionPropuesta($accion, [
        'evidencias' => [UploadedFile::fake()->create('cronograma.pdf', 50, 'application/pdf')],
    ]);

    $this->actingAs($solicitante)->put(route('acciones.actualizar', $accion), $datos)
        ->assertRedirect(route('acciones.mis-propuestas.detalle', $accion))
        ->assertSessionHasNoErrors();

    expect($accion->evidencias()->count())->toBe(2);
    expect($evidencia->refresh()->getAttributes())->toEqual($evidenciaPrevia);
    $nuevaEvidencia = $accion->evidencias()->whereKeyNot($evidencia->getKey())->firstOrFail();
    expect($nuevaEvidencia->nombreArchivo)->toBe('cronograma.pdf');
    expect($nuevaEvidencia->idUsuarioCarga)->toBe($solicitante->getKey());
    Storage::disk('public')->assertExists(['evidencias/original.pdf', $nuevaEvidencia->ubicacionArchivo]);
});

it('ignora los datos protegidos enviados junto con los campos editables', function (): void {
    $solicitante = UsuarioInstitucional::factory()->estudiante()->create();
    $otroUsuario = UsuarioInstitucional::factory()->maestro()->create();
    $accion = AccionSustentabilidad::factory()->pendienteDeRevision()
        ->for($solicitante, 'solicitante')->create();
    $datosProtegidos = $accion->only(['folio', 'fechaRegistro', 'idUsuarioSolicitante', 'idEstadoAccion']);
    $datos = datosEdicionPropuesta($accion, [
        'folio' => 'FOLIO-MANIPULADO',
        'fechaRegistro' => '2020-01-01',
        'idUsuarioSolicitante' => $otroUsuario->getKey(),
        'idEstadoAccion' => EstadoAccion::idPara(EstadoAccionEnum::Aprobada),
    ]);

    $this->actingAs($solicitante)->put(route('acciones.actualizar', $accion), $datos)
        ->assertRedirect(route('acciones.mis-propuestas.detalle', $accion))
        ->assertSessionHasNoErrors();

    expect($accion->refresh()->only(array_keys($datosProtegidos)))->toEqual($datosProtegidos);
    expect($accion->nombre)->toBe('Jornada de recuperación de áreas verdes');
    expect($accion->historialEstados()->count())->toBe(0);
});

it('vuelve a verificar el estado persistido aunque el modelo conserve un estado editable anterior', function (): void {
    $solicitante = UsuarioInstitucional::factory()->estudiante()->create();
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->pendienteDeRevision()
        ->for($solicitante, 'solicitante')->create();
    $copiaAnterior = $accion->fresh()->load('estadoAccion');
    EstadoAccion::asegurar(EstadoAccionEnum::Aprobada);
    $accion->dictaminar(EstadoAccionEnum::Aprobada, $coordinadora, 'La propuesta cumple con los requisitos.');
    $historialPrevio = $accion->historialEstados()->get()->map->getAttributes()->all();
    $nombrePrevio = $accion->nombre;

    expect(fn () => $copiaAnterior->actualizarPropuesta(datosEdicionPropuesta($copiaAnterior), [], $solicitante))
        ->toThrow(AuthorizationException::class);

    expect($accion->refresh()->nombre)->toBe($nombrePrevio);
    expect($accion->estadoAccion->nombre)->toBe(EstadoAccionEnum::Aprobada);
    expect($accion->historialEstados()->get()->map->getAttributes()->all())->toBe($historialPrevio);
});

it('revierte los datos y el reenvío y elimina solo los archivos nuevos cuando falla una evidencia', function (): void {
    Storage::fake('public');
    $solicitante = UsuarioInstitucional::factory()->estudiante()->create();
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->pendienteDeRevision()
        ->for($solicitante, 'solicitante')->create();
    EstadoAccion::asegurar(EstadoAccionEnum::CorreccionesSolicitadas);
    $accion->dictaminar(EstadoAccionEnum::CorreccionesSolicitadas, $coordinadora, 'Detalla las actividades.');
    $datosPrevios = $accion->refresh()->getAttributes();
    $historialPrevio = $accion->historialEstados()->get()->map->getAttributes()->all();
    Storage::disk('public')->put('evidencias/original.pdf', '%PDF-1.4 evidencia original');
    $accion->evidencias()->create([
        'nombreArchivo' => 'original.pdf',
        'ubicacionArchivo' => 'evidencias/original.pdf',
        'tipoArchivo' => 'application/pdf',
        'fechaCarga' => now(),
        'idUsuarioCarga' => $solicitante->getKey(),
    ]);
    $archivoFallido = Mockery::mock(UploadedFile::class);
    $archivoFallido->shouldReceive('store')->once()->andThrow(new RuntimeException('Fallo de almacenamiento.'));
    $archivos = [UploadedFile::fake()->create('cronograma.pdf', 50, 'application/pdf'), $archivoFallido];

    expect(fn () => $accion->actualizarPropuesta(datosEdicionPropuesta($accion), $archivos, $solicitante))
        ->toThrow(RuntimeException::class, 'Fallo de almacenamiento.');

    expect($accion->refresh()->getAttributes())->toEqual($datosPrevios);
    expect($accion->historialEstados()->get()->map->getAttributes()->all())->toBe($historialPrevio);
    expect($accion->evidencias()->count())->toBe(1);
    expect(Storage::disk('public')->allFiles())->toBe(['evidencias/original.pdf']);
});
