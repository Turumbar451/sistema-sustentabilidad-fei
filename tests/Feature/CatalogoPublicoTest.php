<?php

declare(strict_types=1);

use App\Enums\EstadoAccionEnum;
use App\Enums\FormaTrabajoEnum;
use App\Models\AccionSustentabilidad;
use App\Models\Participacion;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(LazilyRefreshDatabase::class);

it('muestra el catálogo como página principal con el menú público para visitantes', function () {
    $this->get('/')
        ->assertOk()
        ->assertViewIs('accion-sustentabilidad.consultar')
        ->assertSee('Menú principal')
        ->assertSee('Catálogo público')
        ->assertSee('Aún no hay acciones de sustentabilidad publicadas')
        ->assertDontSee('Filtrar resultados')
        ->assertDontSee('type="search"', false)
        ->assertDontSee('name="orden"', false)
        ->assertDontSee('Menú de la Coordinadora')
        ->assertDontSee('Mis propuestas')
        ->assertDontSee('Registrar propuesta')
        ->assertDontSee('Evaluación de propuestas')
        ->assertSee('href="'.route('acciones.consultar').'"', false);
});

it('muestra acciones publicadas reales y oculta las propuestas pendientes', function () {
    AccionSustentabilidad::factory()->aprobada()->create([
        'nombre' => 'Jornada pública de recuperación verde',
        'descripcion' => 'Recuperación de espacios universitarios.',
    ]);
    AccionSustentabilidad::factory()->pendienteDeRevision()->create(['nombre' => 'Propuesta privada']);

    $this->get(route('acciones.consultar'))
        ->assertOk()
        ->assertViewIs('accion-sustentabilidad.consultar')
        ->assertSee('Explora las acciones de sustentabilidad')
        ->assertSee('Jornada pública de recuperación verde')
        ->assertSee('Recuperación de espacios universitarios.')
        ->assertDontSee('Propuesta privada')
        ->assertViewHas('acciones', fn ($acciones) => $acciones->total() === 1);
});

it('muestra las etiquetas de estados públicos y conserva sus valores en la base', function (EstadoAccionEnum $estado, string $valor, string $etiqueta) {
    $accion = AccionSustentabilidad::factory()->enEstado($estado)->create([
        'nombre' => 'Acción de prueba de etiquetas',
    ]);

    $respuesta = $this->get(route('acciones.consultar'))
        ->assertOk()
        ->assertViewHas('acciones', fn ($acciones) => $acciones->modelKeys() === [$accion->getKey()]);

    $documento = new DOMDocument;
    $documento->loadHTML('<?xml encoding="UTF-8">'.$respuesta->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($documento);
    $tarjeta = $xpath->query('//article[@aria-labelledby="accion-'.$accion->getKey().'"]')->item(0);
    expect($tarjeta)->not->toBeNull();
    expect($tarjeta->textContent)->toContain($etiqueta);
    expect($accion->estadoAccion->nombre->value)->toBe($valor);

    $this->get(route('acciones.detalle', ['accionSustentabilidad' => $accion]))
        ->assertOk()
        ->assertSee($etiqueta);
})->with([
    'aprobada' => [EstadoAccionEnum::Aprobada, 'Aprobada', 'Aprobada'],
    'en ejecución' => [EstadoAccionEnum::EnEjecucion, 'En ejecucion', 'En ejecución'],
    'finalizada' => [EstadoAccionEnum::Finalizada, 'Finalizada', 'Finalizada'],
]);

it('muestra primero las acciones registradas más recientemente', function () {
    AccionSustentabilidad::factory()->aprobada()->create([
        'folio' => 'ORD-A', 'nombre' => 'Alfa', 'fechaRegistro' => '2026-01-01 09:00:00', 'fechaInicio' => '2026-03-01',
    ]);
    AccionSustentabilidad::factory()->aprobada()->create([
        'folio' => 'ORD-B', 'nombre' => 'Beta', 'fechaRegistro' => '2026-01-03 09:00:00', 'fechaInicio' => null,
    ]);
    AccionSustentabilidad::factory()->aprobada()->create([
        'folio' => 'ORD-C', 'nombre' => 'Gamma', 'fechaRegistro' => '2026-01-02 09:00:00', 'fechaInicio' => '2026-02-01',
    ]);

    $this->get(route('acciones.consultar'))
        ->assertOk()
        ->assertSeeInOrder(['ORD-B', 'ORD-C', 'ORD-A']);
});

it('pagina nueve acciones y permite consultar la segunda página', function () {
    AccionSustentabilidad::factory()->aprobada()->count(10)->create(['nombre' => 'Iniciativa paginada']);
    Event::fake(['eloquent.retrieved: '.AccionSustentabilidad::class]);

    $this->get(route('acciones.consultar'))
        ->assertOk()
        ->assertViewHas('acciones', fn ($acciones) => $acciones->count() === 9 && $acciones->total() === 10);
    Event::assertDispatchedTimes('eloquent.retrieved: '.AccionSustentabilidad::class, 9);

    $this->get(route('acciones.consultar', ['page' => 2]))
        ->assertOk()
        ->assertViewHas('acciones', fn ($acciones) => $acciones->count() === 1 && $acciones->currentPage() === 2);
    Event::assertDispatchedTimes('eloquent.retrieved: '.AccionSustentabilidad::class, 10);
});

it('ignora los parámetros de búsqueda filtros y orden de enlaces antiguos', function () {
    AccionSustentabilidad::factory()->aprobada()->count(10)->sequence(
        ['nombre' => 'Alfa', 'fechaRegistro' => '2026-01-01 09:00:00'],
        ['nombre' => 'Beta', 'fechaRegistro' => '2026-01-02 09:00:00'],
    )->create();
    AccionSustentabilidad::factory()->pendienteDeRevision()->create(['nombre' => 'Propuesta privada']);

    $this->get(route('acciones.consultar', [
        'q' => 'sin coincidencias',
        'buscar' => ['texto inválido'],
        'busqueda' => 'sin coincidencias',
        'ejes' => [-1],
        'idEjeTrabajo' => -1,
        'modalidad' => 'Inexistente',
        'formaTrabajo' => 'Inexistente',
        'estado' => 'Pendiente de revision',
        'idEstadoAccion' => -1,
        'fechaRegistroDesde' => '2099-01-01',
        'fechaRegistroHasta' => '2099-01-02',
        'orden' => 'az',
    ]))->assertOk()
        ->assertSeeInOrder(['Beta', 'Alfa'])
        ->assertDontSee('Propuesta privada')
        ->assertViewHas('acciones', fn ($acciones) => $acciones->total() === 10
            && $acciones->nextPageUrl() === route('acciones.consultar', ['page' => 2]));
});

it('muestra el detalle publicado con forma de trabajo y participantes', function () {
    $accion = AccionSustentabilidad::factory()->finalizada()->create([
        'nombre' => 'Acción concluida',
        'formaTrabajo' => FormaTrabajoEnum::EquipoConformado,
        'requerimientos' => 'Material reutilizable',
        'fechaInicio' => '2026-11-12',
        'fechaTermino' => null,
        'fechaRegistro' => '2026-11-01 10:00:00',
    ]);
    Participacion::factory()->create(['idAccion' => $accion->getKey()]);

    $this->get(route('acciones.detalle', ['accionSustentabilidad' => $accion]))
        ->assertOk()
        ->assertViewIs('accion-sustentabilidad.detalle')
        ->assertSee('Acción concluida')
        ->assertSee('Equipo conformado')
        ->assertSee('Material reutilizable')
        ->assertSee('Descripción de la acción de sustentabilidad')
        ->assertSee('12/11/2026')
        ->assertSee('01/11/2026')
        ->assertSee('Por definir')
        ->assertViewHas('accion', fn (AccionSustentabilidad $detalle) => $detalle->participaciones_count === 1 && $detalle->estadoAccion->nombre === EstadoAccionEnum::Finalizada);
});

it('responde 404 para el detalle de una acción no pública', function (EstadoAccionEnum $estado) {
    $accion = AccionSustentabilidad::factory()->enEstado($estado)->create();

    $this->get(route('acciones.detalle', ['accionSustentabilidad' => $accion]))->assertNotFound();
})->with([EstadoAccionEnum::PendienteDeRevision, EstadoAccionEnum::CorreccionesSolicitadas, EstadoAccionEnum::Rechazada]);

it('responde 404 cuando la acción no existe o el identificador no es numérico', function (string $id) {
    $this->get(route('acciones.detalle', ['accionSustentabilidad' => $id]))->assertNotFound();
})->with(['999999', 'invalido']);

it('rechaza números de página inválidos', function (mixed $pagina) {
    $this->getJson(route('acciones.consultar', ['page' => $pagina]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('page');
})->with([
    'cero' => [0],
    'negativo' => [-1],
    'texto' => ['invalido'],
    'arreglo' => [[1]],
]);

it('escapa contenido almacenado al mostrar el catálogo y el detalle', function () {
    $nombre = '<script>alert("xss")</script>';
    $accion = AccionSustentabilidad::factory()->aprobada()->create(['nombre' => $nombre]);

    $this->get(route('acciones.consultar'))->assertOk()->assertSee($nombre)->assertDontSee($nombre, false);
    $this->get(route('acciones.detalle', ['accionSustentabilidad' => $accion]))->assertOk()->assertSee($nombre)->assertDontSee($nombre, false);
});
