<?php

declare(strict_types=1);

use App\Enums\EstadoAccionEnum;
use App\Enums\RolSistemaEnum;
use App\Models\AccionSustentabilidad;
use App\Models\EjeTrabajo;
use App\Models\EstadoAccion;
use App\Models\HistorialEstadoAccion;
use App\Models\UsuarioInstitucional;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(LazilyRefreshDatabase::class);

beforeEach(function (): void {
    $this->app->instance('env', 'local');
    $this->withoutVite();
});

function iniciarSesionLocalIteracion1(TestCase $test, string $identificador): void
{
    $formulario = $test->get(route('acceso-local.mostrar'))->assertOk();
    $test->withCookie(config('session.cookie'), $formulario->getCookie(config('session.cookie'))->getValue());
    $test->withHeader('X-CSRF-TOKEN', session()->token());

    $respuesta = $test->post(route('acceso-local.iniciar'), [
        'identificadorInstitucional' => $identificador,
    ])->assertRedirectToRoute('acciones.consultar')
        ->assertSessionHasNoErrors();

    $test->withCookie(config('session.cookie'), $respuesta->getCookie(config('session.cookie'))->getValue());
    $test->withHeader('X-CSRF-TOKEN', session()->token());
    Auth::forgetGuards();
}

function cerrarSesionLocalIteracion1(TestCase $test): void
{
    $respuesta = $test->post(route('sesion.cerrar'))->assertRedirectToRoute('acciones.consultar');

    $test->withCookie(config('session.cookie'), $respuesta->getCookie(config('session.cookie'))->getValue());
    $test->withHeader('X-CSRF-TOKEN', session()->token());
    Auth::forgetGuards();
    $test->assertGuest('web');
}

it('conecta cada perfil local con sus rutas permitidas y rechaza las restringidas sin usar API externa', function (
    string $identificador,
    RolSistemaEnum $rol,
    array $rutasPermitidas,
    array $rutasProhibidas,
): void {
    Http::preventStrayRequests();
    $this->seed(DatabaseSeeder::class);
    $usuario = UsuarioInstitucional::buscarPorIdentificador($identificador);

    iniciarSesionLocalIteracion1($this, $identificador);

    $this->get(route('acciones.consultar'))
        ->assertOk()
        ->assertSee($usuario->nombreCompleto)
        ->assertSee($rol->value);
    $this->assertAuthenticatedAs($usuario, 'web');

    foreach ($rutasPermitidas as $ruta) {
        $this->get(route($ruta))->assertOk();
    }

    foreach ($rutasProhibidas as [$metodo, $ruta]) {
        $this->{$metodo}(route($ruta))->assertForbidden();
    }

    cerrarSesionLocalIteracion1($this);

    $this->get(route('acciones.mis-propuestas'))->assertRedirectToRoute('acceso-local.mostrar');
    Http::assertNothingSent();
})->with([
    'Estudiante' => ['S20260001', RolSistemaEnum::Estudiante, [
        'acciones.formulario-registro', 'acciones.mis-propuestas',
    ], [['get', 'evaluacion.propuestas.index']]],
    'Maestro' => ['M0001', RolSistemaEnum::Maestro, [
        'acciones.formulario-registro', 'acciones.mis-propuestas',
    ], [['get', 'evaluacion.propuestas.index']]],
    'CoordinadoraSustentabilidad' => ['P0001', RolSistemaEnum::CoordinadoraSustentabilidad, [
        'acciones.formulario-registro', 'acciones.mis-propuestas', 'evaluacion.propuestas.index',
    ], []],
    'Director' => ['P0002', RolSistemaEnum::Director, [], [
        ['get', 'acciones.formulario-registro'],
        ['post', 'acciones.registrar'],
        ['get', 'acciones.mis-propuestas'],
        ['get', 'evaluacion.propuestas.index'],
    ]],
]);

it('publica la propuesta solo después de registrar corregir reenviar y aprobar conservando todo el historial', function (string $identificador): void {
    Http::preventStrayRequests();
    $this->travelTo('2026-11-29 10:00:00');
    $this->seed(DatabaseSeeder::class);
    $solicitante = UsuarioInstitucional::buscarPorIdentificador($identificador);
    $coordinadora = UsuarioInstitucional::buscarPorIdentificador('P0001');
    $eje = EjeTrabajo::factory()->create();
    $datos = [
        'nombre' => 'Huerto comunitario de la iteración 1',
        'descripcion' => 'Recuperación del jardín universitario con participación de la comunidad.',
        'idEjeTrabajo' => $eje->getKey(),
        'modalidad' => 'Presencial',
        'formaTrabajo' => 'Equipo conformado',
        'fechaInicio' => '2026-12-10',
        'fechaTermino' => '2026-12-12',
        'requerimientos' => 'Semillas y herramientas de jardinería.',
    ];

    iniciarSesionLocalIteracion1($this, $identificador);
    $this->get(route('acciones.formulario-registro'))->assertOk();
    $this->post(route('acciones.registrar'), $datos)
        ->assertRedirectToRoute('acciones.mis-propuestas')
        ->assertSessionHasNoErrors();

    $accion = AccionSustentabilidad::query()->where('nombre', $datos['nombre'])->sole();
    $estadoPendiente = EstadoAccion::idPara(EstadoAccionEnum::PendienteDeRevision);
    $this->assertDatabaseHas(AccionSustentabilidad::class, [
        'idAccion' => $accion->getKey(),
        'idUsuarioSolicitante' => $solicitante->getKey(),
        'idEstadoAccion' => $estadoPendiente,
    ]);
    $historialInicial = $accion->historialEstados()->sole();
    $this->assertDatabaseHas(HistorialEstadoAccion::class, [
        'idHistorial' => $historialInicial->getKey(),
        'idAccion' => $accion->getKey(),
        'idEstadoAccion' => $estadoPendiente,
        'idUsuarioResponsable' => $solicitante->getKey(),
        'fechaCambio' => '2026-11-29 10:00:00',
    ]);
    $this->get(route('acciones.mis-propuestas'))
        ->assertOk()->assertSee($accion->nombre)->assertSee('Pendiente de revisión');
    $this->get(route('acciones.mis-propuestas.detalle', $accion))
        ->assertOk()->assertSee($accion->folio)->assertSee($historialInicial->motivo);
    $this->get(route('evaluacion.propuestas.detalle', $accion))->assertForbidden();
    $this->post(route('evaluacion.propuestas.dictaminar', $accion), [
        'estado' => EstadoAccionEnum::Aprobada->value,
        'motivo' => 'Intento de aprobación sin permiso.',
    ])->assertForbidden();
    expect($accion->historialEstados()->count())->toBe(1);

    cerrarSesionLocalIteracion1($this);
    $this->get(route('acciones.consultar'))->assertOk()->assertDontSee($accion->nombre);
    $this->get(route('acciones.detalle', $accion))->assertNotFound();

    iniciarSesionLocalIteracion1($this, 'P0001');
    $this->get(route('evaluacion.propuestas.index'))
        ->assertOk()->assertSee($accion->folio)->assertSee($accion->nombre);
    $this->get(route('evaluacion.propuestas.detalle', $accion))
        ->assertOk()
        ->assertSee($datos['descripcion'])
        ->assertSee($solicitante->nombreCompleto)
        ->assertSee($historialInicial->motivo);
    $this->get(route('acciones.mis-propuestas.detalle', $accion))->assertForbidden();
    $this->get(route('acciones.editar', $accion))->assertForbidden();

    $respuestaSinMotivo = $this->from(route('evaluacion.propuestas.detalle', $accion))
        ->post(route('evaluacion.propuestas.dictaminar', $accion), [
            'estado' => EstadoAccionEnum::CorreccionesSolicitadas->value,
        ])
        ->assertRedirectToRoute('evaluacion.propuestas.detalle', $accion)
        ->assertSessionHasErrors([
            'motivo' => 'El comentario o motivo es obligatorio para dictaminar la propuesta.',
        ]);

    $this->assertDatabaseHas(AccionSustentabilidad::class, [
        'idAccion' => $accion->getKey(),
        'idEstadoAccion' => $estadoPendiente,
    ]);
    expect($accion->historialEstados()->count())->toBe(1);
    $this->withCookie(config('session.cookie'), $respuestaSinMotivo->getCookie(config('session.cookie'))->getValue())
        ->get(route('evaluacion.propuestas.detalle', $accion))
        ->assertOk()->assertSee('El comentario o motivo es obligatorio para dictaminar la propuesta.');

    $this->travel(1)->minutes();
    $motivoCorreccion = 'Detalla los materiales y ajusta el cronograma del huerto.';
    $this->post(route('evaluacion.propuestas.dictaminar', $accion), [
        'estado' => EstadoAccionEnum::CorreccionesSolicitadas->value,
        'motivo' => $motivoCorreccion,
    ])->assertRedirectToRoute('evaluacion.propuestas.detalle', $accion)
        ->assertSessionHasNoErrors();

    $accion->refresh();
    expect($accion->estadoAccion->nombre)->toBe(EstadoAccionEnum::CorreccionesSolicitadas);
    $this->assertDatabaseHas(HistorialEstadoAccion::class, [
        'idAccion' => $accion->getKey(),
        'idEstadoAccion' => $accion->idEstadoAccion,
        'idUsuarioResponsable' => $coordinadora->getKey(),
        'fechaCambio' => '2026-11-29 10:01:00',
        'motivo' => $motivoCorreccion,
    ]);
    $historialPrevio = $accion->historialEstados()->get()->map->getAttributes()->all();
    expect($historialPrevio)->toHaveCount(2);

    $this->get(route('evaluacion.propuestas.detalle', $accion))
        ->assertOk()
        ->assertSee('En espera de correcciones')
        ->assertDontSee('name="estado"', false);

    cerrarSesionLocalIteracion1($this);
    $this->get(route('acciones.consultar'))->assertOk()->assertDontSee($accion->nombre);
    $this->get(route('acciones.detalle', $accion))->assertNotFound();

    iniciarSesionLocalIteracion1($this, $identificador);
    $this->get(route('acciones.mis-propuestas.detalle', $accion))
        ->assertOk()->assertSee('Correcciones solicitadas')->assertSee($motivoCorreccion);
    $this->get(route('acciones.editar', $accion))
        ->assertOk()->assertSee($accion->nombre)->assertSee($motivoCorreccion);

    $this->travel(1)->minutes();
    $datosCorregidos = array_replace($datos, [
        'nombre' => 'Huerto comunitario con cronograma corregido',
        'descripcion' => 'Siembra y mantenimiento del huerto en dos jornadas con materiales reutilizados.',
        'fechaTermino' => '2026-12-15',
        'requerimientos' => 'Diez palas, veinte pares de guantes y semillas donadas.',
    ]);
    $this->put(route('acciones.actualizar', $accion), $datosCorregidos)
        ->assertRedirectToRoute('acciones.mis-propuestas.detalle', $accion)
        ->assertSessionHasNoErrors();

    $accion->refresh();
    $this->assertDatabaseHas(AccionSustentabilidad::class, [
        'idAccion' => $accion->getKey(),
        'idUsuarioSolicitante' => $solicitante->getKey(),
        'idEstadoAccion' => $estadoPendiente,
        'nombre' => $datosCorregidos['nombre'],
        'descripcion' => $datosCorregidos['descripcion'],
        'requerimientos' => $datosCorregidos['requerimientos'],
    ]);
    expect($accion->fechaTermino->format('Y-m-d'))->toBe('2026-12-15');
    expect($accion->historialEstados()->count())->toBe(3);
    expect($accion->historialEstados()->whereIn('idHistorial', array_column($historialPrevio, 'idHistorial'))
        ->get()->map->getAttributes()->all())->toBe($historialPrevio);
    $this->assertDatabaseHas(HistorialEstadoAccion::class, [
        'idAccion' => $accion->getKey(),
        'idEstadoAccion' => $estadoPendiente,
        'idUsuarioResponsable' => $solicitante->getKey(),
        'fechaCambio' => '2026-11-29 10:02:00',
        'motivo' => 'El solicitante corrigió la propuesta y la reenvió a revisión.',
    ]);

    cerrarSesionLocalIteracion1($this);
    $this->get(route('acciones.consultar'))->assertOk()->assertDontSee($accion->nombre);
    $this->get(route('acciones.detalle', $accion))->assertNotFound();

    iniciarSesionLocalIteracion1($this, 'P0001');
    $this->get(route('evaluacion.propuestas.index'))
        ->assertOk()->assertSee($accion->nombre)->assertSee('Pendiente de revisión');
    $this->get(route('evaluacion.propuestas.detalle', $accion))
        ->assertOk()->assertSee($datosCorregidos['descripcion'])->assertSee($motivoCorreccion)
        ->assertSee('name="estado"', false)
        ->assertDontSee('En espera de correcciones');
    $historialAntesDeAprobar = $accion->historialEstados()->get()->map->getAttributes()->all();

    $this->travel(1)->minutes();
    $motivoAprobacion = 'Las correcciones atienden las observaciones; se aprueba su publicación.';
    $this->post(route('evaluacion.propuestas.dictaminar', $accion), [
        'estado' => EstadoAccionEnum::Aprobada->value,
        'motivo' => $motivoAprobacion,
    ])->assertRedirectToRoute('evaluacion.propuestas.detalle', $accion)
        ->assertSessionHasNoErrors();

    $accion->refresh();
    expect($accion->estadoAccion->nombre)->toBe(EstadoAccionEnum::Aprobada);
    $historialCompleto = $accion->historialEstados()->with('estadoAccion')->get();
    expect($historialCompleto->pluck('estadoAccion.nombre')->all())->toBe([
        EstadoAccionEnum::PendienteDeRevision,
        EstadoAccionEnum::CorreccionesSolicitadas,
        EstadoAccionEnum::PendienteDeRevision,
        EstadoAccionEnum::Aprobada,
    ]);
    expect($historialCompleto->take(3)->map->getAttributes()->all())->toBe($historialAntesDeAprobar);
    $this->assertDatabaseHas(HistorialEstadoAccion::class, [
        'idAccion' => $accion->getKey(),
        'idEstadoAccion' => $accion->idEstadoAccion,
        'idUsuarioResponsable' => $coordinadora->getKey(),
        'fechaCambio' => '2026-11-29 10:03:00',
        'motivo' => $motivoAprobacion,
    ]);
    $this->get(route('evaluacion.propuestas.index'))->assertOk()->assertDontSee($accion->nombre);

    cerrarSesionLocalIteracion1($this);
    $this->get(route('acciones.consultar'))->assertOk()->assertSee($accion->nombre);
    $this->get(route('acciones.detalle', $accion))
        ->assertOk()->assertSee($accion->nombre)->assertSee($datosCorregidos['descripcion']);

    iniciarSesionLocalIteracion1($this, $identificador);
    $this->get(route('acciones.mis-propuestas'))->assertOk()->assertSee($accion->nombre)->assertSee('Aprobada');
    $this->get(route('acciones.mis-propuestas.detalle', $accion))
        ->assertOk()
        ->assertSeeInOrder([$historialInicial->motivo, $motivoCorreccion, $motivoAprobacion]);
    $this->get(route('acciones.editar', $accion))->assertForbidden();
    Http::assertNothingSent();
})->with([
    'solicitante Estudiante' => ['S20260001'],
    'solicitante Maestro' => ['M0001'],
]);
