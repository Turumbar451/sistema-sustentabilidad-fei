<?php

declare(strict_types=1);

use App\Actions\AccionSustentabilidad\RegistrarPropuesta;
use App\Enums\EstadoAccionEnum;
use App\Enums\FormaTrabajoEnum;
use App\Enums\RolSistemaEnum;
use App\Models\AccionSustentabilidad;
use App\Models\EjeTrabajo;
use App\Models\EstadoAccion;
use App\Models\Evidencia;
use App\Models\UsuarioInstitucional;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToCreateDirectory;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-11-18 10:00:00');
});

dataset('solicitantes sujetos al bloqueo de fechas', [
    'estudiante' => [RolSistemaEnum::Estudiante],
    'maestro' => [RolSistemaEnum::Maestro],
]);

function datosRegistroDeAccion(EjeTrabajo $eje): array
{
    return [
        'nombre' => 'Jornada de recuperación verde',
        'descripcion' => 'Recuperación de espacios universitarios con materiales reutilizables.',
        'idEjeTrabajo' => $eje->getKey(),
        'modalidad' => 'Presencial',
        'formaTrabajo' => 'Equipo conformado',
        'fechaInicio' => '2026-12-01',
        'fechaTermino' => '2026-12-01',
        'requerimientos' => 'Herramientas de jardinería.',
    ];
}

it('muestra el formulario antes de resolver el detalle y utiliza los ejes reales ordenados', function () {
    $usuario = UsuarioInstitucional::factory()->estudiante()->create();
    $zeta = EjeTrabajo::factory()->create(['nombre' => 'Zeta']);
    $alfa = EjeTrabajo::factory()->create(['nombre' => 'Alfa']);

    $this->actingAs($usuario)->get(route('acciones.formulario-registro'))
        ->assertOk()
        ->assertViewIs('accion-sustentabilidad.registrar')
        ->assertViewHas('ejesTrabajo', fn ($ejes) => $ejes->modelKeys() === [$alfa->getKey(), $zeta->getKey()])
        ->assertSee('action="'.route('acciones.registrar').'"', false)
        ->assertSee('enctype="multipart/form-data"', false)
        ->assertSee('name="_token"', false)
        ->assertSee('value="'.$alfa->getKey().'"', false)
        ->assertSee('name="formaTrabajo"', false)
        ->assertSee('Nombre de la propuesta')
        ->assertDontSee('name="accion"', false)
        ->assertDontSee('value="enviar"', false)
        ->assertSee('Mis propuestas')
        ->assertDontSee('Evaluación de propuestas')
        ->assertDontSee('Menú de la Coordinadora');
});

it('explica la revisión de la Coordinadora antes de publicar propuestas de estudiantes y maestros', function (RolSistemaEnum $rol) {
    $usuario = UsuarioInstitucional::factory()->create();
    $usuario->asignarRol($rol);

    $this->actingAs($usuario)->get(route('acciones.formulario-registro'))
        ->assertOk()
        ->assertSee('Registro para evaluación')
        ->assertSee('Tu propuesta queda Pendiente de revisión para evaluación de la Coordinadora antes de publicarse.')
        ->assertSee('La propuesta se registra como Pendiente de revisión.')
        ->assertSee('La Coordinadora evalúa la propuesta antes de publicarla en el catálogo público.')
        ->assertDontSee('Aprobación y publicación')
        ->assertDontSee('La propuesta queda aprobada directamente.');
})->with([
    'estudiante' => [RolSistemaEnum::Estudiante],
    'maestro' => [RolSistemaEnum::Maestro],
]);

it('presenta el registro como una acción y explica su publicación directa a la Coordinadora', function () {
    $usuario = UsuarioInstitucional::factory()->create();
    $usuario->asignarRol(RolSistemaEnum::CoordinadoraSustentabilidad);

    $this->actingAs($usuario)->get(route('acciones.formulario-registro'))
        ->assertOk()
        ->assertSee('Registro de acción')
        ->assertSee('Nueva acción')
        ->assertSee('Datos de la acción')
        ->assertSee('Nombre de la acción')
        ->assertSee('Registrar acción')
        ->assertSee('Mis acciones')
        ->assertSee('Aprobación y publicación')
        ->assertSee('Tu acción se publica en el catálogo con el estado inicial que selecciones.')
        ->assertSee('La acción se registra como Aprobada o Finalizada (Realizada), según tu selección.')
        ->assertSee('La acción de sustentabilidad se publica en el catálogo público.')
        ->assertDontSee('Nueva propuesta')
        ->assertDontSee('Enviar propuesta')
        ->assertDontSee('Registrar propuesta')
        ->assertDontSee('Registro para evaluación')
        ->assertDontSee('Pendiente de revisión')
        ->assertDontSee('La Coordinadora evalúa la propuesta antes de publicarla en el catálogo público.');
});

it('muestra los campos CU06 solo para la coordinadora con Aprobada seleccionada por defecto', function (RolSistemaEnum $rol, bool $esCoordinadora) {
    $usuario = UsuarioInstitucional::factory()->conRol($rol)->create();

    $respuesta = $this->actingAs($usuario)->get(route('acciones.formulario-registro'))->assertOk();

    if ($esCoordinadora) {
        $respuesta->assertSee('name="estadoInicial"', false)
            ->assertSee('name="numeroParticipantes"', false)
            ->assertSee('Finalizada (Realizada)')
            ->assertSee('data-campos-evidencias', false);
        $documento = new DOMDocument;
        $documento->loadHTML('<?xml encoding="UTF-8">'.$respuesta->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($documento);
        expect($xpath->evaluate('string(//select[@name="estadoInicial"]/option[@selected]/@value)'))->toBe('Aprobada');
        expect($documento->getElementById('numeroParticipantes')->getAttribute('min'))->toBe('0');
        expect($documento->getElementById('numeroParticipantes')->hasAttribute('required'))->toBeFalse();
    } else {
        $respuesta->assertDontSee('name="estadoInicial"', false)
            ->assertDontSee('name="numeroParticipantes"', false)
            ->assertDontSee('data-campos-evidencias', false)
            ->assertSee('id="evidencias"', false);
    }
})->with([
    'coordinadora' => [RolSistemaEnum::CoordinadoraSustentabilidad, true],
    'estudiante' => [RolSistemaEnum::Estudiante, false],
    'maestro' => [RolSistemaEnum::Maestro, false],
]);

it('conserva el estado elegido y vuelve a mostrar el formulario ante un total con formato inválido', function () {
    $usuario = UsuarioInstitucional::factory()->coordinadora()->create();
    $eje = EjeTrabajo::factory()->create();
    $formulario = route('acciones.formulario-registro');

    $respuesta = $this->actingAs($usuario)->from($formulario)->post(route('acciones.registrar'), [
        ...datosRegistroDeAccion($eje),
        'estadoInicial' => EstadoAccionEnum::Finalizada->value,
        'numeroParticipantes' => ['incorrecto'],
    ])->assertRedirect($formulario)->assertSessionHasErrors('numeroParticipantes');

    $formularioRespuesta = $this->withCookie(config('session.cookie'), $respuesta->getCookie(config('session.cookie'))->getValue())
        ->get($formulario)->assertOk()->assertSee('El número de participantes debe ser un entero.');
    $documento = new DOMDocument;
    $documento->loadHTML('<?xml encoding="UTF-8">'.$formularioRespuesta->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($documento);
    expect($xpath->evaluate('string(//select[@name="estadoInicial"]/option[@selected]/@value)'))->toBe('Finalizada');
    $this->assertDatabaseCount('AccionSustentabilidad', 0);
});

it('rechaza el registro sin usuario fuera de local y no guarda datos ni archivos', function () {
    Storage::fake('public');

    $this->post(route('acciones.registrar'))->assertForbidden();

    $this->assertDatabaseCount('AccionSustentabilidad', 0);
    $this->assertDatabaseCount('Evidencia', 0);
    Storage::disk('public')->assertEmpty();
});

it('registra la propuesta del usuario actual como pendiente e ignora campos controlados por el servidor', function (string $forma) {
    $this->travelTo('2026-11-18 10:00:00');
    $usuario = UsuarioInstitucional::factory()->estudiante()->create();
    $otroUsuario = UsuarioInstitucional::factory()->create();
    $eje = EjeTrabajo::factory()->create();
    $estadoAprobada = EstadoAccion::idPara(EstadoAccionEnum::Aprobada);
    $datos = array_replace(datosRegistroDeAccion($eje), [
        'nombre' => str_repeat('N', 200),
        'formaTrabajo' => $forma,
        'requerimientos' => null,
        'idUsuarioSolicitante' => $otroUsuario->getKey(),
        'idEstadoAccion' => $estadoAprobada,
        'folio' => 'FOLIO-ALTERADO',
        'fechaRegistro' => '2000-01-01 00:00:00',
    ]);

    $respuesta = $this->actingAs($usuario)->post(route('acciones.registrar'), $datos);

    $accion = AccionSustentabilidad::query()->with('estadoAccion')->sole();
    $mensaje = "La propuesta {$accion->folio} se registró como Pendiente de revision.";
    $respuesta->assertRedirect(route('acciones.mis-propuestas'))->assertSessionHas('status', $mensaje);
    expect($accion->idUsuarioSolicitante)->toBe($usuario->getKey());
    expect($accion->estadoAccion->nombre)->toBe(EstadoAccionEnum::PendienteDeRevision);
    expect($accion->formaTrabajo)->toBe(FormaTrabajoEnum::from($forma));
    expect($accion->modalidad)->toBe('Presencial');
    expect($accion->folio)->toBe(sprintf('%03d', $accion->getKey()))->not->toBe('FOLIO-ALTERADO');
    expect($accion->fechaRegistro->format('Y-m-d H:i:s'))->toBe('2026-11-18 10:00:00');
    expect($accion->requerimientos)->toBeNull();
    $this->assertDatabaseCount('HistorialEstadoAccion', 1);
    $this->assertDatabaseHas('HistorialEstadoAccion', [
        'idAccion' => $accion->getKey(),
        'idEstadoAccion' => $accion->idEstadoAccion,
        'idUsuarioResponsable' => $usuario->getKey(),
        'fechaCambio' => '2026-11-18 10:00:00',
    ]);
    $this->assertDatabaseCount('Evidencia', 0);
    $this->get(route('acciones.consultar'))->assertOk()->assertSee($mensaje)->assertDontSee($datos['nombre']);
})->with(['Individual', 'Equipo conformado']);

it('aprueba directamente una acción de la Coordinadora con fechas pasadas y sin evidencias', function () {
    Storage::fake('public');
    $this->travelTo('2026-12-08 10:00:00');
    $usuario = UsuarioInstitucional::factory()->create();
    $usuario->asignarRol(RolSistemaEnum::CoordinadoraSustentabilidad);
    $eje = EjeTrabajo::factory()->create();
    $datos = [
        ...datosRegistroDeAccion($eje),
        'idEstadoAccion' => EstadoAccion::idPara(EstadoAccionEnum::PendienteDeRevision),
    ];

    $respuesta = $this->actingAs($usuario)->post(route('acciones.registrar'), $datos);

    $accion = AccionSustentabilidad::query()->with(['estadoAccion', 'evidencias'])->sole();
    $mensaje = "La acción {$accion->folio} se registró como Aprobada.";
    $respuesta->assertRedirect(route('acciones.consultar'))->assertSessionHas('status', $mensaje);
    expect($accion->estadoAccion->nombre)->toBe(EstadoAccionEnum::Aprobada);
    expect($accion->idUsuarioSolicitante)->toBe($usuario->getKey());
    expect($accion->evidencias)->toBeEmpty();
    expect($accion->folio)->toBe(sprintf('%03d', $accion->getKey()));
    expect($accion->fechaInicio->format('Y-m-d'))->toBe('2026-12-01');
    expect($accion->fechaTermino->format('Y-m-d'))->toBe('2026-12-01');
    $this->assertDatabaseCount('HistorialEstadoAccion', 1);
    $this->assertDatabaseHas('HistorialEstadoAccion', [
        'idAccion' => $accion->getKey(),
        'idEstadoAccion' => EstadoAccion::idPara(EstadoAccionEnum::Aprobada),
        'idUsuarioResponsable' => $usuario->getKey(),
        'motivo' => 'Registro y aprobación directa de la Coordinadora de Sustentabilidad.',
    ]);

    Storage::disk('public')->assertEmpty();

    $this->get(route('acciones.consultar'))->assertOk()->assertSee($datos['nombre']);
});

it('registra acciones en el estado elegido con asistentes y descripciones vinculadas por archivo', function (EstadoAccionEnum $estado, string $motivo) {
    Storage::fake('public');
    $usuario = UsuarioInstitucional::factory()->coordinadora()->create();
    $eje = EjeTrabajo::factory()->create();

    $this->actingAs($usuario)->post(route('acciones.registrar'), [
        ...datosRegistroDeAccion($eje),
        'estadoInicial' => $estado->value,
        'numeroParticipantes' => '25',
        'evidencias' => [
            2 => UploadedFile::fake()->create('informe.pdf', 10, 'application/pdf'),
            7 => UploadedFile::fake()->image('jornada.jpg'),
        ],
        'descripcionesEvidencias' => [2 => 'Informe de la jornada.', 7 => null],
    ])->assertRedirect(route('acciones.consultar'))->assertSessionHasNoErrors();

    $accion = AccionSustentabilidad::query()->with(['estadoAccion', 'evidencias'])->sole();
    expect($accion->estadoAccion->nombre)->toBe($estado);
    expect($accion->numeroParticipantes)->toBe(25);
    $this->assertDatabaseHas('AccionSustentabilidad', [
        'idAccion' => $accion->getKey(),
        'numeroParticipantes' => 25,
        'idUsuarioSolicitante' => $usuario->getKey(),
    ]);
    $this->assertDatabaseCount('Participacion', 0);
    $this->assertDatabaseCount('HistorialEstadoAccion', 1);
    $this->assertDatabaseHas('HistorialEstadoAccion', [
        'idAccion' => $accion->getKey(),
        'idEstadoAccion' => $accion->idEstadoAccion,
        'idUsuarioResponsable' => $usuario->getKey(),
        'motivo' => $motivo,
    ]);
    expect($accion->evidencias)->toHaveCount(2);
    foreach ($accion->evidencias as $evidencia) {
        expect($evidencia->descripcion)->toBe($evidencia->nombreArchivo === 'informe.pdf' ? 'Informe de la jornada.' : null);
        expect($evidencia->idUsuarioCarga)->toBe($usuario->getKey());
        expect($evidencia->fechaCarga->format('Y-m-d H:i:s'))->toBe('2026-11-18 10:00:00');
        Storage::disk('public')->assertExists($evidencia->ubicacionArchivo);
    }
})->with([
    'aprobada' => [EstadoAccionEnum::Aprobada, 'Registro y aprobación directa de la Coordinadora de Sustentabilidad.'],
    'finalizada' => [EstadoAccionEnum::Finalizada, 'Registro directo de acción finalizada por la Coordinadora de Sustentabilidad.'],
]);

it('permite omitir el total de asistentes o registrar nulo cero y el límite de la columna', function (array $datos, ?int $esperado) {
    $usuario = UsuarioInstitucional::factory()->coordinadora()->create();
    $eje = EjeTrabajo::factory()->create();

    $this->actingAs($usuario)->post(route('acciones.registrar'), [
        ...datosRegistroDeAccion($eje),
        ...$datos,
    ])->assertRedirect(route('acciones.consultar'))->assertSessionHasNoErrors();

    expect(AccionSustentabilidad::query()->sole()->numeroParticipantes)->toBe($esperado);
    $this->assertDatabaseHas('AccionSustentabilidad', ['numeroParticipantes' => $esperado]);
    $this->assertDatabaseCount('Participacion', 0);
})->with([
    'omitido' => [[], null],
    'nulo' => [['numeroParticipantes' => null], null],
    'cero' => [['numeroParticipantes' => 0], 0],
    'máximo entero sin signo' => [['numeroParticipantes' => 4294967295], 4294967295],
]);

it('rechaza estados iniciales asistentes y descripciones inválidos sin guardar el registro', function (string $campo, mixed $valor, string $mensaje) {
    Storage::fake('public');
    $usuario = UsuarioInstitucional::factory()->coordinadora()->create();
    $eje = EjeTrabajo::factory()->create();

    $this->actingAs($usuario)->postJson(route('acciones.registrar'), [
        ...datosRegistroDeAccion($eje),
        $campo => $valor,
    ])->assertUnprocessable()->assertJsonValidationErrors([$campo === 'descripcionesEvidencias' ? $campo.'.0' : $campo => $mensaje]);

    $this->assertDatabaseCount('AccionSustentabilidad', 0);
    $this->assertDatabaseCount('HistorialEstadoAccion', 0);
    $this->assertDatabaseCount('Evidencia', 0);
    Storage::disk('public')->assertEmpty();
})->with([
    'asistentes negativos' => ['numeroParticipantes', -1, 'El número de participantes debe ser mayor o igual a cero.'],
    'asistentes decimales' => ['numeroParticipantes', 1.5, 'El número de participantes debe ser un entero.'],
    'asistentes fuera de rango' => ['numeroParticipantes', 4294967296, 'El número de participantes no puede superar los 4294967295 asistentes.'],
    'estado pendiente' => ['estadoInicial', EstadoAccionEnum::PendienteDeRevision->value, 'El estado inicial debe ser Aprobada o Finalizada.'],
    'estado desconocido' => ['estadoInicial', 'Realizada', 'El estado inicial debe ser Aprobada o Finalizada.'],
    'estado vacío' => ['estadoInicial', null, 'Selecciona el estado inicial de la acción.'],
    'descripción no textual' => ['descripcionesEvidencias', [['incorrecta']], 'La descripción de cada evidencia debe ser un texto.'],
    'descripción extensa' => ['descripcionesEvidencias', [str_repeat('D', 1201)], 'La descripción de cada evidencia no puede superar los 1200 caracteres.'],
]);

it('impide que estudiantes o maestros usen el estado inicial y el total propios de CU06', function (RolSistemaEnum $rol) {
    $usuario = UsuarioInstitucional::factory()->conRol($rol)->create();
    $eje = EjeTrabajo::factory()->create();

    $this->actingAs($usuario)->post(route('acciones.registrar'), [
        ...datosRegistroDeAccion($eje),
        'estadoInicial' => EstadoAccionEnum::Finalizada->value,
        'numeroParticipantes' => 25,
    ])->assertRedirect(route('acciones.mis-propuestas'))->assertSessionHasNoErrors();

    $accion = AccionSustentabilidad::query()->with('estadoAccion')->sole();
    expect($accion->estadoAccion->nombre)->toBe(EstadoAccionEnum::PendienteDeRevision);
    expect($accion->numeroParticipantes)->toBeNull();
    $this->assertDatabaseCount('Participacion', 0);
})->with([RolSistemaEnum::Estudiante, RolSistemaEnum::Maestro]);

it('valida la transición inicial también al invocar el registro directamente', function () {
    Storage::fake('public');
    $usuario = UsuarioInstitucional::factory()->coordinadora()->create();
    $datos = [
        ...datosRegistroDeAccion(EjeTrabajo::factory()->create()),
        'estadoInicial' => EstadoAccionEnum::Rechazada->value,
    ];

    expect(fn () => (new RegistrarPropuesta)->ejecutar($datos, usuarioSolicitante: $usuario))
        ->toThrow(DomainException::class, 'La transición de estado no está permitida.');

    $this->assertDatabaseCount('AccionSustentabilidad', 0);
    $this->assertDatabaseCount('HistorialEstadoAccion', 0);
    Storage::disk('public')->assertEmpty();
});

it('bloquea fechas anteriores a hoy en los calendarios de estudiantes y maestros', function (RolSistemaEnum $rol) {
    $this->travelTo('2026-12-08 10:00:00');
    $usuario = UsuarioInstitucional::factory()->conRol($rol)->create();

    $respuesta = $this->actingAs($usuario)->get(route('acciones.formulario-registro'))
        ->assertOk()
        ->assertSee('Selecciona hoy o una fecha posterior.');

    $documento = new DOMDocument;
    $documento->loadHTML('<?xml encoding="UTF-8">'.$respuesta->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    expect($documento->getElementById('fechaInicio')->getAttribute('min'))->toBe('2026-12-08');
    expect($documento->getElementById('fechaTermino')->getAttribute('min'))->toBe('2026-12-08');
})->with('solicitantes sujetos al bloqueo de fechas');

it('rechaza el inicio pasado de una propuesta sin guardar datos ni evidencias', function (RolSistemaEnum $rol, string $termino) {
    Storage::fake('public');
    $this->travelTo('2026-12-08 10:00:00');
    $usuario = UsuarioInstitucional::factory()->conRol($rol)->create();
    $datos = array_replace(datosRegistroDeAccion(EjeTrabajo::factory()->create()), [
        'fechaInicio' => '2026-12-07',
        'fechaTermino' => $termino,
        'evidencias' => [UploadedFile::fake()->create('plan.pdf', 10, 'application/pdf')],
    ]);

    $this->actingAs($usuario)->from(route('acciones.formulario-registro'))
        ->post(route('acciones.registrar'), $datos)
        ->assertRedirect(route('acciones.formulario-registro'))
        ->assertSessionHasErrors(['fechaInicio' => 'La fecha de inicio debe ser hoy o una fecha posterior.'])
        ->assertSessionHasInput('fechaInicio', '2026-12-07');

    $this->assertDatabaseCount('AccionSustentabilidad', 0);
    $this->assertDatabaseCount('HistorialEstadoAccion', 0);
    $this->assertDatabaseCount('Evidencia', 0);
    Storage::disk('public')->assertEmpty();
})->with('solicitantes sujetos al bloqueo de fechas')->with([
    'término pasado' => ['2026-12-07'],
    'término futuro' => ['2026-12-10'],
]);

it('acepta propuestas que inician hoy o después incluso al final del día', function (RolSistemaEnum $rol, string $fecha) {
    $this->travelTo('2026-12-08 23:59:59');
    $usuario = UsuarioInstitucional::factory()->conRol($rol)->create();
    $datos = array_replace(datosRegistroDeAccion(EjeTrabajo::factory()->create()), [
        'fechaInicio' => $fecha,
        'fechaTermino' => $fecha,
    ]);

    $this->actingAs($usuario)->post(route('acciones.registrar'), $datos)
        ->assertRedirect(route('acciones.mis-propuestas'))
        ->assertSessionHasNoErrors();

    $accion = AccionSustentabilidad::query()->with('estadoAccion')->sole();
    expect($accion->fechaInicio->format('Y-m-d'))->toBe($fecha);
    expect($accion->fechaTermino->format('Y-m-d'))->toBe($fecha);
    expect($accion->idUsuarioSolicitante)->toBe($usuario->getKey());
    expect($accion->estadoAccion->nombre)->toBe(EstadoAccionEnum::PendienteDeRevision);
    $this->assertDatabaseCount('HistorialEstadoAccion', 1);
})->with('solicitantes sujetos al bloqueo de fechas')->with([
    'hoy' => ['2026-12-08'],
    'mañana' => ['2026-12-09'],
]);

it('permite fechas pasadas a la Coordinadora aunque también tenga el rol de maestra', function () {
    $this->travelTo('2026-12-08 10:00:00');
    $usuario = UsuarioInstitucional::factory()->coordinadora()->maestro()->create();
    $datos = datosRegistroDeAccion(EjeTrabajo::factory()->create());

    $respuesta = $this->actingAs($usuario)->get(route('acciones.formulario-registro'))->assertOk();
    $documento = new DOMDocument;
    $documento->loadHTML('<?xml encoding="UTF-8">'.$respuesta->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    expect($documento->getElementById('fechaInicio')->hasAttribute('min'))->toBeFalse();

    $this->post(route('acciones.registrar'), $datos)
        ->assertRedirect(route('acciones.consultar'))
        ->assertSessionHasNoErrors();

    $accion = AccionSustentabilidad::query()->with('estadoAccion')->sole();
    expect($accion->estadoAccion->nombre)->toBe(EstadoAccionEnum::Aprobada);
    expect($accion->fechaInicio->format('Y-m-d'))->toBe('2026-12-01');
    $this->assertDatabaseCount('HistorialEstadoAccion', 1);
});

it('exige que el término sea posterior o igual al inicio también para la Coordinadora', function () {
    $usuario = UsuarioInstitucional::factory()->coordinadora()->create();
    $datos = array_replace(datosRegistroDeAccion(EjeTrabajo::factory()->create()), [
        'fechaInicio' => '2026-11-16',
        'fechaTermino' => '2026-11-15',
    ]);

    $this->actingAs($usuario)->post(route('acciones.registrar'), $datos)
        ->assertSessionHasErrors(['fechaTermino' => 'La fecha de término debe ser igual o posterior a la fecha de inicio.']);

    $this->assertDatabaseCount('AccionSustentabilidad', 0);
    $this->assertDatabaseCount('HistorialEstadoAccion', 0);
});

it('usa acción en los errores de campos obligatorios de la Coordinadora', function () {
    $usuario = UsuarioInstitucional::factory()->coordinadora()->create();

    $this->actingAs($usuario)->post(route('acciones.registrar'), [])
        ->assertSessionHasErrors([
            'nombre' => 'Escribe el nombre de la acción.',
            'descripcion' => 'Describe la acción.',
        ]);

    $this->assertDatabaseCount('AccionSustentabilidad', 0);
    $this->assertDatabaseCount('HistorialEstadoAccion', 0);
});

it('guarda evidencias PDF JPG y PNG hasta cinco MB con rutas generadas y el usuario que las carga', function () {
    Storage::fake('public');
    $usuario = UsuarioInstitucional::factory()->create();
    $usuario->asignarRol(RolSistemaEnum::CoordinadoraSustentabilidad);
    $eje = EjeTrabajo::factory()->create();
    $archivos = [
        UploadedFile::fake()->create('apoyo.pdf', 5120, 'application/pdf'),
        UploadedFile::fake()->create('foto.jpg', 128, 'image/jpeg'),
        UploadedFile::fake()->create('grafica.png', 128, 'image/png'),
    ];

    $this->actingAs($usuario)->post(route('acciones.registrar'), [
        ...datosRegistroDeAccion($eje),
        'evidencias' => $archivos,
    ])->assertRedirect(route('acciones.consultar'));

    $accion = AccionSustentabilidad::query()->with(['evidencias', 'estadoAccion'])->sole();
    expect($accion->estadoAccion->nombre)->toBe(EstadoAccionEnum::Aprobada);
    expect($accion->evidencias)->toHaveCount(3);
    expect($accion->evidencias->pluck('nombreArchivo')->all())->toBe(['apoyo.pdf', 'foto.jpg', 'grafica.png']);
    expect($accion->evidencias->pluck('tipoArchivo')->all())->toBe(['application/pdf', 'image/jpeg', 'image/png']);

    foreach ($accion->evidencias as $evidencia) {
        Storage::disk('public')->assertExists($evidencia->ubicacionArchivo);
        expect($evidencia->idUsuarioCarga)->toBe($usuario->getKey());
        expect(basename($evidencia->ubicacionArchivo))->not->toBe($evidencia->nombreArchivo);
    }
});

it('valida los campos del dominio antes de insertar la propuesta', function (string $campo, mixed $valor, string $mensaje) {
    $usuario = UsuarioInstitucional::factory()->estudiante()->create();
    $eje = EjeTrabajo::factory()->create();

    $this->actingAs($usuario)->postJson(route('acciones.registrar'), [
        ...datosRegistroDeAccion($eje),
        $campo => $valor,
    ])->assertUnprocessable()->assertJsonValidationErrors([$campo => $mensaje]);

    $this->assertDatabaseCount('AccionSustentabilidad', 0);
    $this->assertDatabaseCount('HistorialEstadoAccion', 0);
})->with([
    'nombre obligatorio' => ['nombre', '', 'Escribe el nombre de la propuesta.'],
    'nombre texto' => ['nombre', ['incorrecto'], 'El nombre debe ser un texto.'],
    'nombre supera la columna' => ['nombre', str_repeat('N', 201), 'El nombre no puede superar los 200 caracteres.'],
    'descripción obligatoria' => ['descripcion', '', 'Describe la propuesta.'],
    'descripción texto' => ['descripcion', ['incorrecto'], 'La descripción debe ser un texto.'],
    'descripción extensa' => ['descripcion', str_repeat('D', 1201), 'La descripción no puede superar los 1200 caracteres.'],
    'eje obligatorio' => ['idEjeTrabajo', '', 'Selecciona un eje de trabajo.'],
    'eje numérico' => ['idEjeTrabajo', 'agua', 'El eje de trabajo debe ser un identificador válido.'],
    'eje inexistente' => ['idEjeTrabajo', 2147483647, 'El eje de trabajo seleccionado no existe.'],
    'modalidad diferente de forma de trabajo' => ['modalidad', 'Individual', 'Selecciona Presencial, Virtual o Híbrida como modalidad.'],
    'forma de trabajo desconocida' => ['formaTrabajo', 'Virtual', 'Selecciona Individual o Equipo conformado como forma de trabajo.'],
    'inicio inválido' => ['fechaInicio', '2026-02-30', 'La fecha de inicio debe tener el formato AAAA-MM-DD y ser válida.'],
    'término inválido' => ['fechaTermino', 'incorrecta', 'La fecha de término debe tener el formato AAAA-MM-DD y ser válida.'],
    'término anterior' => ['fechaTermino', '2026-11-30', 'La fecha de término debe ser igual o posterior a la fecha de inicio.'],
    'requerimientos texto' => ['requerimientos', ['incorrecto'], 'Los requerimientos deben ser un texto.'],
    'requerimientos extensos' => ['requerimientos', str_repeat('R', 601), 'Los requerimientos no pueden superar los 600 caracteres.'],
    'evidencias como lista' => ['evidencias', 'incorrectas', 'Las evidencias deben enviarse como una lista de archivos.'],
]);

it('rechaza evidencias no permitidas o mayores de cinco MB sin guardar archivos', function (string $caso) {
    Storage::fake('public');
    $usuario = UsuarioInstitucional::factory()->estudiante()->create();
    $eje = EjeTrabajo::factory()->create();
    [$archivo, $mensaje] = match ($caso) {
        'tipo inválido' => [UploadedFile::fake()->create('programa.exe', 10, 'application/x-msdownload'), 'Las evidencias solo pueden ser archivos PDF, JPG o PNG.'],
        'tamaño excesivo' => [UploadedFile::fake()->create('apoyo.pdf', 5121, 'application/pdf'), 'Cada evidencia puede pesar como máximo 5 MB.'],
    };

    $this->actingAs($usuario)->postJson(route('acciones.registrar'), [
        ...datosRegistroDeAccion($eje),
        'evidencias' => [$archivo],
    ])->assertUnprocessable()->assertJsonValidationErrors(['evidencias.0' => $mensaje]);

    $this->assertDatabaseCount('AccionSustentabilidad', 0);
    $this->assertDatabaseCount('Evidencia', 0);
    Storage::disk('public')->assertEmpty();
})->with(['tipo inválido', 'tamaño excesivo']);

it('inspecciona el contenido real de una evidencia aunque el cliente la presente como JPG', function () {
    Storage::fake('public');
    $usuario = UsuarioInstitucional::factory()->estudiante()->create();
    $eje = EjeTrabajo::factory()->create();
    $temporal = UploadedFile::fake()->createWithContent('foto.jpg', '<?php echo "archivo inválido";');
    $archivo = new UploadedFile($temporal->getPathname(), 'foto.jpg', 'image/jpeg', null, true);

    $this->actingAs($usuario)->postJson(route('acciones.registrar'), [
        ...datosRegistroDeAccion($eje),
        'evidencias' => [$archivo],
    ])->assertUnprocessable()->assertJsonValidationErrors([
        'evidencias.0' => 'Las evidencias solo pueden ser archivos PDF, JPG o PNG.',
    ]);

    $this->assertDatabaseCount('AccionSustentabilidad', 0);
    $this->assertDatabaseCount('Evidencia', 0);
    Storage::disk('public')->assertEmpty();
});

it('conserva los datos del formulario y muestra errores escapando el contenido anterior', function () {
    $usuario = UsuarioInstitucional::factory()->estudiante()->create();
    $eje = EjeTrabajo::factory()->create();
    $nombre = '<script>alert("xss")</script>';
    $formulario = route('acciones.formulario-registro');

    $respuesta = $this->actingAs($usuario)->from($formulario)->post(route('acciones.registrar'), [
        ...datosRegistroDeAccion($eje),
        'nombre' => $nombre,
        'fechaTermino' => '2026-11-30',
    ]);
    $respuesta->assertRedirect($formulario)
        ->assertSessionHasErrors(['fechaTermino' => 'La fecha de término debe ser igual o posterior a la fecha de inicio.'])
        ->assertSessionHasInput('nombre', $nombre);

    $this->withCookie(config('session.cookie'), $respuesta->getCookie(config('session.cookie'))->getValue())
        ->get($formulario)->assertOk()->assertSee($nombre)->assertDontSee($nombre, false)
        ->assertSee('La fecha de término debe ser igual o posterior a la fecha de inicio.');
});

it('genera folios consecutivos para propuestas y acciones registradas en el mismo instante', function () {
    $this->travelTo('2026-11-18 10:00:00');
    $usuario = UsuarioInstitucional::factory()->estudiante()->create();
    $coordinadora = UsuarioInstitucional::factory()->coordinadora()->create();
    $eje = EjeTrabajo::factory()->create();
    $datos = datosRegistroDeAccion($eje);

    $registro = new RegistrarPropuesta;
    $primera = $registro->ejecutar($datos, usuarioSolicitante: $usuario);
    $segunda = $registro->ejecutar($datos, usuarioSolicitante: $coordinadora);
    $tercera = $registro->ejecutar($datos, usuarioSolicitante: $usuario);

    expect($primera->folio)->toBe(sprintf('%03d', $primera->getKey()));
    expect((int) $segunda->folio)->toBe((int) $primera->folio + 1);
    expect((int) $tercera->folio)->toBe((int) $segunda->folio + 1);
    foreach ([$primera, $segunda, $tercera] as $accion) {
        $this->assertDatabaseHas('AccionSustentabilidad', [
            'idAccion' => $accion->getKey(),
            'folio' => sprintf('%03d', $accion->getKey()),
        ]);
    }
    $this->assertDatabaseCount('AccionSustentabilidad', 3);
    $this->assertDatabaseCount('HistorialEstadoAccion', 3);
});

it('conserva los folios existentes y continúa el consecutivo sin recortarlo al superar tres dígitos', function () {
    $anterior = AccionSustentabilidad::factory()->create([
        'idAccion' => 999,
        'folio' => 'FEI-2026-LEGADO',
    ]);
    $usuario = UsuarioInstitucional::factory()->estudiante()->create();
    $datos = datosRegistroDeAccion(EjeTrabajo::factory()->create());

    $accion = (new RegistrarPropuesta)->ejecutar($datos, usuarioSolicitante: $usuario);

    expect($accion->getKey())->toBeGreaterThanOrEqual(1000);
    expect($accion->folio)->toBe((string) $accion->getKey());
    $this->assertDatabaseHas('AccionSustentabilidad', [
        'idAccion' => $accion->getKey(),
        'folio' => (string) $accion->getKey(),
    ]);
    expect($anterior->refresh()->folio)->toBe('FEI-2026-LEGADO');
    $this->assertDatabaseCount('AccionSustentabilidad', 2);
    $this->assertDatabaseCount('HistorialEstadoAccion', 1);
});

it('continúa la numeración al cambiar de año', function () {
    $usuario = UsuarioInstitucional::factory()->estudiante()->create();
    $datos = array_replace(datosRegistroDeAccion(EjeTrabajo::factory()->create()), [
        'fechaInicio' => '2027-01-02',
        'fechaTermino' => '2027-01-02',
    ]);
    $registro = new RegistrarPropuesta;
    $this->travelTo('2026-12-31 23:59:59');
    $primera = $registro->ejecutar($datos, usuarioSolicitante: $usuario);

    $this->travelTo('2027-01-01 00:00:00');
    $segunda = $registro->ejecutar($datos, usuarioSolicitante: $usuario);

    expect((int) $segunda->folio)->toBe((int) $primera->folio + 1);
    $this->assertDatabaseHas('AccionSustentabilidad', [
        'idAccion' => $segunda->getKey(),
        'folio' => sprintf('%03d', $segunda->getKey()),
    ]);
    $this->assertDatabaseCount('AccionSustentabilidad', 2);
    $this->assertDatabaseCount('HistorialEstadoAccion', 2);
});

it('revierte la propuesta y su historial si no puede escribir una evidencia', function () {
    $disco = Storage::fake('public');
    $disco->put('evidencias', 'Archivo previo que impide crear la carpeta.');
    $usuario = UsuarioInstitucional::factory()->create();
    $eje = EjeTrabajo::factory()->create();
    $datos = [...datosRegistroDeAccion($eje), 'idUsuarioSolicitante' => $usuario->getKey()];

    expect(fn () => (new RegistrarPropuesta)->ejecutar($datos, [
        UploadedFile::fake()->create('apoyo.pdf', 10, 'application/pdf'),
    ]))->toThrow(UnableToCreateDirectory::class);

    $this->assertDatabaseCount('AccionSustentabilidad', 0);
    $this->assertDatabaseCount('HistorialEstadoAccion', 0);
    $this->assertDatabaseCount('Evidencia', 0);
    expect($disco->get('evidencias'))->toBe('Archivo previo que impide crear la carpeta.');
});

it('borra los archivos nuevos y revierte todos los registros si falla la segunda evidencia', function () {
    $disco = Storage::fake('public');
    $usuario = UsuarioInstitucional::factory()->create();
    $eje = EjeTrabajo::factory()->create();
    $datos = [...datosRegistroDeAccion($eje), 'idUsuarioSolicitante' => $usuario->getKey()];
    $eventosOriginales = Evidencia::getEventDispatcher();
    Evidencia::setEventDispatcher(clone $eventosOriginales);
    $evidenciasCreadas = 0;
    Evidencia::creating(function () use (&$evidenciasCreadas): void {
        $evidenciasCreadas++;

        if ($evidenciasCreadas === 2) {
            throw new RuntimeException('Fallo al registrar la segunda evidencia.');
        }
    });

    try {
        expect(fn () => (new RegistrarPropuesta)->ejecutar($datos, [
            UploadedFile::fake()->create('primera.pdf', 10, 'application/pdf'),
            UploadedFile::fake()->create('segunda.pdf', 10, 'application/pdf'),
        ]))->toThrow(RuntimeException::class, 'Fallo al registrar la segunda evidencia.');
    } finally {
        Evidencia::setEventDispatcher($eventosOriginales);
    }

    $this->assertDatabaseCount('AccionSustentabilidad', 0);
    $this->assertDatabaseCount('HistorialEstadoAccion', 0);
    $this->assertDatabaseCount('Evidencia', 0);
    $disco->assertEmpty();
});
