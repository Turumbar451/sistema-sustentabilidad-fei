<?php

declare(strict_types=1);

use App\Enums\EstadoAccionEnum;
use App\Enums\RolSistemaEnum;
use App\Models\AccionSustentabilidad;
use App\Models\Evidencia;
use App\Models\Participacion;
use App\Models\Rol;
use App\Models\UsuarioInstitucional;
use App\Models\UsuarioRol;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

it('finaliza por HTTP una acción aprobada y vincula archivos descripciones y asistentes a su registro', function () {
    $this->travelTo('2026-12-10 12:00:00');
    $disco = Storage::fake('public');
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->aprobada()->create([
        'numeroParticipantes' => 12,
        'fechaRegistro' => '2026-11-01 10:00:00',
    ]);
    $folio = $accion->folio;
    $solicitante = $accion->idUsuarioSolicitante;
    $accion->historialEstados()->create([
        'idEstadoAccion' => $accion->idEstadoAccion,
        'idUsuarioResponsable' => $coordinadora->getKey(),
        'fechaCambio' => '2026-11-01 10:00:00',
        'motivo' => 'Aprobación inicial.',
    ]);
    Participacion::factory()->create(['idAccion' => $accion->getKey()]);

    $this->actingAs($coordinadora)->post(route('acciones.incorporar-evidencias', $accion), [
        'numeroParticipantes' => '0',
        'evidencias' => [
            2 => UploadedFile::fake()->create('reporte.pdf', 10, 'application/pdf'),
            7 => UploadedFile::fake()->image('jornada.jpg'),
        ],
        'descripcionesEvidencias' => [2 => 'Reporte de la actividad.', 7 => null],
        'idAccion' => 2147483647,
        'idUsuarioCarga' => $solicitante,
        'identidadesEvidencias' => ['solo se usan para restaurar el formulario'],
    ])->assertRedirectToRoute('acciones.detalle', $accion)
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', "Las evidencias de la acción {$folio} se guardaron y su estado cambió a Finalizada.");

    $accion->refresh()->load('evidencias');
    expect($accion->estadoAccion->nombre)->toBe(EstadoAccionEnum::Finalizada);
    $this->assertDatabaseHas('AccionSustentabilidad', [
        'idAccion' => $accion->getKey(),
        'folio' => $folio,
        'idUsuarioSolicitante' => $solicitante,
        'fechaRegistro' => '2026-11-01 10:00:00',
        'numeroParticipantes' => 0,
    ]);
    $this->assertDatabaseCount('AccionSustentabilidad', 1);
    $this->assertDatabaseCount('Participacion', 1);
    $this->assertDatabaseCount('HistorialEstadoAccion', 2);
    $this->assertDatabaseHas('HistorialEstadoAccion', [
        'idAccion' => $accion->getKey(),
        'idEstadoAccion' => $accion->idEstadoAccion,
        'idUsuarioResponsable' => $coordinadora->getKey(),
        'fechaCambio' => '2026-12-10 12:00:00',
    ]);
    expect($accion->evidencias)->toHaveCount(2);
    foreach ($accion->evidencias as $evidencia) {
        expect($evidencia->idUsuarioCarga)->toBe($coordinadora->getKey());
        expect($evidencia->descripcion)->toBe($evidencia->nombreArchivo === 'reporte.pdf' ? 'Reporte de la actividad.' : null);
        $disco->assertExists($evidencia->ubicacionArchivo);
    }
});

it('conserva asistentes y admite descripciones omitidas al cerrar desde HTTP', function () {
    $disco = Storage::fake('public');
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->aprobada()->create(['numeroParticipantes' => 25]);

    $this->actingAs($coordinadora)->post(route('acciones.incorporar-evidencias', $accion), [
        'numeroParticipantes' => '',
        'evidencias' => [UploadedFile::fake()->create('reporte.pdf', 10, 'application/pdf')],
    ])->assertRedirectToRoute('acciones.detalle', $accion)->assertSessionHasNoErrors();

    expect($accion->refresh()->numeroParticipantes)->toBe(25);
    $evidencia = $accion->evidencias()->sole();
    expect($evidencia->descripcion)->toBeNull();
    $disco->assertExists($evidencia->ubicacionArchivo);
});

it('rechaza por HTTP archivos y metadatos inválidos sin modificar la acción', function (string $campo, mixed $valor, string $claveError, string $mensaje) {
    $disco = Storage::fake('public');
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->aprobada()->create(['numeroParticipantes' => 12]);
    $valor = $valor instanceof Closure ? $valor() : $valor;
    $datos = [
        'evidencias' => [UploadedFile::fake()->create('reporte.pdf', 10, 'application/pdf')],
        $campo => $valor instanceof UploadedFile
            ? [new UploadedFile($valor->getPathname(), 'foto.jpg', 'image/jpeg', null, true)]
            : $valor,
    ];

    $this->actingAs($coordinadora)->postJson(route('acciones.incorporar-evidencias', $accion), $datos)
        ->assertUnprocessable()->assertJsonValidationErrors([$claveError => $mensaje]);

    expect($accion->refresh()->estadoAccion->nombre)->toBe(EstadoAccionEnum::Aprobada);
    expect($accion->numeroParticipantes)->toBe(12);
    $this->assertDatabaseCount('HistorialEstadoAccion', 0);
    $this->assertDatabaseCount('Evidencia', 0);
    $disco->assertEmpty();
})->with([
    'sin archivos' => ['evidencias', [], 'evidencias', 'Adjunta al menos una evidencia para finalizar la acción.'],
    'lista inválida' => ['evidencias', 'incorrectas', 'evidencias', 'Las evidencias deben enviarse como una lista de archivos.'],
    'archivo demasiado grande' => ['evidencias', fn () => [UploadedFile::fake()->create('reporte.pdf', 5121, 'application/pdf')], 'evidencias.0', 'Cada evidencia puede pesar como máximo 5 MB.'],
    'contenido inválido' => ['evidencias', fn () => UploadedFile::fake()->createWithContent('foto.jpg', '<?php echo "inválido";'), 'evidencias.0', 'Las evidencias solo pueden ser archivos PDF, JPG o PNG.'],
    'total negativo' => ['numeroParticipantes', -1, 'numeroParticipantes', 'El número de participantes debe ser mayor o igual a cero.'],
    'total decimal' => ['numeroParticipantes', 1.5, 'numeroParticipantes', 'El número de participantes debe ser un entero.'],
    'total fuera de rango' => ['numeroParticipantes', 4294967296, 'numeroParticipantes', 'El número de participantes no puede superar los 4294967295 asistentes.'],
    'descripciones no son lista' => ['descripcionesEvidencias', 'incorrectas', 'descripcionesEvidencias', 'Las descripciones de evidencias deben enviarse como una lista.'],
    'descripción no textual' => ['descripcionesEvidencias', [['incorrecta']], 'descripcionesEvidencias.0', 'La descripción de cada evidencia debe ser un texto.'],
    'descripción extensa' => ['descripcionesEvidencias', [str_repeat('D', 1201)], 'descripcionesEvidencias.0', 'La descripción de cada evidencia no puede superar los 1200 caracteres.'],
]);

it('devuelve 403 a visitantes y perfiles sin permiso para incorporar evidencias', function (?RolSistemaEnum $rol) {
    $disco = Storage::fake('public');
    if ($rol !== null) {
        $this->actingAs(UsuarioInstitucional::factory()->conRol($rol)->create());
    }
    $accion = AccionSustentabilidad::factory()->aprobada()->create();

    $this->post(route('acciones.incorporar-evidencias', $accion), [
        'evidencias' => [UploadedFile::fake()->create('reporte.pdf', 10, 'application/pdf')],
    ])->assertForbidden();

    expect($accion->refresh()->estadoAccion->nombre)->toBe(EstadoAccionEnum::Aprobada);
    $this->assertDatabaseCount('Evidencia', 0);
    $this->assertDatabaseCount('HistorialEstadoAccion', 0);
    $disco->assertEmpty();
})->with([null, RolSistemaEnum::Estudiante, RolSistemaEnum::Maestro, RolSistemaEnum::Director]);

it('rechaza también a una coordinadora cuyo rol ya no está vigente', function () {
    $disco = Storage::fake('public');
    $usuario = UsuarioInstitucional::factory()->create();
    UsuarioRol::factory()->historico()->create([
        'idUsuario' => $usuario->getKey(),
        'idRol' => Rol::idPara(RolSistemaEnum::CoordinadoraSustentabilidad),
    ]);
    $accion = AccionSustentabilidad::factory()->aprobada()->create();

    $this->actingAs($usuario)->post(route('acciones.incorporar-evidencias', $accion), [
        'evidencias' => [UploadedFile::fake()->create('reporte.pdf', 10, 'application/pdf')],
    ])->assertForbidden();

    $this->assertDatabaseCount('Evidencia', 0);
    $disco->assertEmpty();
});

it('devuelve 422 para el cierre de un estado diferente de Aprobada', function (EstadoAccionEnum $estado) {
    $disco = Storage::fake('public');
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->enEstado($estado)->create();

    $this->actingAs($coordinadora)->postJson(route('acciones.incorporar-evidencias', $accion), [
        'evidencias' => [UploadedFile::fake()->create('reporte.pdf', 10, 'application/pdf')],
    ])->assertUnprocessable()->assertJsonValidationErrors(['evidencias' => 'La transición de estado no está permitida.']);

    expect($accion->refresh()->estadoAccion->nombre)->toBe($estado);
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

it('redirige con errores y conserva metadatos cuando falla la validación desde el formulario', function () {
    $disco = Storage::fake('public');
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->aprobada()->create();
    $detalle = route('acciones.detalle', $accion);

    $respuesta = $this->actingAs($coordinadora)->from($detalle)->post(route('acciones.incorporar-evidencias', $accion), [
        'numeroParticipantes' => '-1',
        'descripcionesEvidencias' => ['Descripción conservada.'],
        'identidadesEvidencias' => ['["foto.jpg",10,1]'],
        'evidencias' => [UploadedFile::fake()->image('foto.jpg')],
    ])->assertRedirect($detalle)
        ->assertSessionHasErrors(['numeroParticipantes' => 'El número de participantes debe ser mayor o igual a cero.'])
        ->assertSessionHasInput('numeroParticipantes', '-1')
        ->assertSessionHasInput('descripcionesEvidencias.0', 'Descripción conservada.')
        ->assertSessionHasInput('identidadesEvidencias.0', '["foto.jpg",10,1]');

    $this->withCookie(config('session.cookie'), $respuesta->getCookie(config('session.cookie'))->getValue())
        ->get($detalle)->assertOk()->assertSee('El número de participantes debe ser mayor o igual a cero.');
    $this->assertDatabaseCount('Evidencia', 0);
    $disco->assertEmpty();
});

it('devuelve 404 si la acción del cierre no existe o el identificador no es numérico', function (string $id) {
    $disco = Storage::fake('public');
    $this->actingAs(UsuarioInstitucional::factory()->coordinadora()->create())
        ->post(route('acciones.incorporar-evidencias', $id), [
            'evidencias' => [UploadedFile::fake()->create('reporte.pdf', 10, 'application/pdf')],
        ])->assertNotFound();

    $this->assertDatabaseCount('Evidencia', 0);
    $disco->assertEmpty();
})->with(['2147483647', 'invalido']);

it('muestra el formulario de cierre solo a la coordinadora en detalles de acciones aprobadas', function (?RolSistemaEnum $rol, bool $visible) {
    $accion = AccionSustentabilidad::factory()->aprobada()->create();
    if ($rol !== null) {
        $usuario = UsuarioInstitucional::factory()->conRol($rol)->create();
        $this->actingAs($usuario);
        $accion->update(['idUsuarioSolicitante' => $usuario->getKey()]);
    }

    $respuesta = $this->get(route('acciones.detalle', $accion))->assertOk();
    $formulario = 'action="'.route('acciones.incorporar-evidencias', $accion).'"';
    if ($visible) {
        $respuesta->assertSee($formulario, false)->assertSee('name="_token"', false)->assertSee('enctype="multipart/form-data"', false);
        $this->get(route('acciones.mis-propuestas.detalle', $accion))->assertOk()->assertSee($formulario, false);
    } else {
        $respuesta->assertDontSee($formulario, false);
        if (in_array($rol, [RolSistemaEnum::Estudiante, RolSistemaEnum::Maestro], true)) {
            $this->get(route('acciones.mis-propuestas.detalle', $accion))->assertOk()->assertDontSee($formulario, false);
        }
    }
})->with([
    'visitante' => [null, false],
    'estudiante' => [RolSistemaEnum::Estudiante, false],
    'maestro' => [RolSistemaEnum::Maestro, false],
    'director' => [RolSistemaEnum::Director, false],
    'coordinadora' => [RolSistemaEnum::CoordinadoraSustentabilidad, true],
]);

it('oculta el formulario después del cierre y al consultar acciones en ejecución', function (EstadoAccionEnum $estado) {
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->enEstado($estado)->create(['idUsuarioSolicitante' => $coordinadora->getKey()]);
    $formulario = 'action="'.route('acciones.incorporar-evidencias', $accion).'"';

    $this->actingAs($coordinadora)->get(route('acciones.detalle', $accion))->assertOk()->assertDontSee($formulario, false);
    $this->get(route('acciones.mis-propuestas.detalle', $accion))->assertOk()->assertDontSee($formulario, false);
})->with([EstadoAccionEnum::Finalizada, EstadoAccionEnum::EnEjecucion]);

it('distingue asistentes de inscritos y escapa las descripciones en todos los detalles', function (?int $total) {
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $accion = AccionSustentabilidad::factory()->finalizada()->create([
        'idUsuarioSolicitante' => $coordinadora->getKey(),
        'numeroParticipantes' => $total,
    ]);
    Participacion::factory()->create(['idAccion' => $accion->getKey()]);
    $descripcion = '<script>alert("evidencia")</script>';
    Evidencia::factory()->create(['idAccion' => $accion->getKey(), 'descripcion' => $descripcion]);
    Evidencia::factory()->create(['idAccion' => $accion->getKey(), 'descripcion' => '0']);

    foreach (['acciones.detalle', 'acciones.mis-propuestas.detalle', 'evaluacion.propuestas.detalle'] as $ruta) {
        if ($ruta !== 'acciones.detalle') {
            $this->actingAs($coordinadora);
        }
        $respuesta = $this->get(route($ruta, $accion))->assertOk()
            ->assertSee($descripcion)->assertDontSee($descripcion, false)
            ->assertSee('Participantes inscritos')
            ->assertViewHas('accion', fn (AccionSustentabilidad $detalle) => $detalle->participaciones_count === 1 && $detalle->evidencias->count() === 2);
        if ($total === null) {
            $respuesta->assertDontSee('Total de asistentes');
        } else {
            $respuesta->assertSee('Total de asistentes');
            $documento = new DOMDocument;
            $documento->loadHTML('<?xml encoding="UTF-8">'.$respuesta->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($documento);
            expect(trim($xpath->evaluate('string(//dt[normalize-space(.)="Total de asistentes"]/following-sibling::dd[1])')))->toBe((string) $total);
        }
    }
})->with([null, 0, 25]);
