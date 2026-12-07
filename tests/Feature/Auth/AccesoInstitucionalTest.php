<?php

declare(strict_types=1);

use App\Actions\Auth\AutenticarConLdap;
use App\Enums\RolSistemaEnum;
use App\Models\Rol;
use App\Models\UsuarioInstitucional;
use App\Models\UsuarioRol;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;

uses(LazilyRefreshDatabase::class);

beforeEach(function (): void {
    config(['services.uv_ldap.enabled' => true, 'services.uv_ldap.domains' => ['uv.mx']]);
    URL::forceScheme('https');
});

it('muestra el formulario institucional con CSRF y sin rellenar la contraseña', function (): void {
    $this->get(route('acceso-institucional.mostrar'))
        ->assertOk()
        ->assertViewIs('auth.acceso-institucional')
        ->assertSee('name="_token"', false)
        ->assertSee('autocomplete="username"', false)
        ->assertSee('type="password"', false)
        ->assertDontSee('name="password" value=', false);

    $this->assertGuest('web');
});

it('conserva el enlace local junto al institucional y oculta el local en producción', function (): void {
    $this->app->instance('env', 'local');

    $this->get(route('acciones.consultar'))->assertOk()
        ->assertSee(route('acceso-local.mostrar'))
        ->assertSee(route('acceso-institucional.mostrar'));

    $this->app->instance('env', 'production');

    $this->get(route('acciones.consultar'))->assertOk()
        ->assertDontSee(route('acceso-local.mostrar'))
        ->assertSee(route('acceso-institucional.mostrar'));
});

it('responde 404 y no contacta LDAP cuando la integración está deshabilitada', function (string $metodo): void {
    config(['services.uv_ldap.enabled' => false]);
    $this->mock(AutenticarConLdap::class)->shouldNotReceive('ejecutar');

    $this->{$metodo}(route('acceso-institucional.mostrar'), [
        'correoInstitucional' => 'persona@uv.mx', 'password' => 'clave-de-prueba',
    ])->assertNotFound();

    $this->assertGuest('web');
})->with(['get', 'post']);

it('inicia sesión con el usuario existente conserva su perfil y regenera la sesión', function (RolSistemaEnum $rol): void {
    $usuario = UsuarioInstitucional::factory()->conRol($rol)->create(['correoInstitucional' => 'persona@uv.mx']);
    $this->mock(AutenticarConLdap::class)->shouldReceive('ejecutar')->once()
        ->with('persona@uv.mx', ' clave con espacios ')->andReturnTrue();
    $this->withSession(['dato_previo' => 'conservado']);
    $sesionAnterior = session()->getId();

    $this->post(route('acceso-institucional.iniciar'), [
        'correoInstitucional' => '  Persona@UV.MX  ',
        'password' => ' clave con espacios ',
    ])->assertRedirectToRoute('acciones.consultar')
        ->assertSessionHasNoErrors()
        ->assertSessionHas(Auth::guard('web')->getName(), $usuario->getKey())
        ->assertSessionHas('dato_previo', 'conservado')
        ->assertSessionMissingInput('password');

    expect(session()->getId())->not->toBe($sesionAnterior);
    Auth::forgetGuards();

    $this->get(route('acciones.consultar'))->assertOk()->assertSee($usuario->nombreCompleto)->assertSee($rol->value);
    $this->assertAuthenticatedAs($usuario, 'web');
    $this->assertDatabaseCount('UsuarioInstitucional', 1);
    $this->assertDatabaseCount('Rol', 1);
    $this->assertDatabaseCount('UsuarioRol', 1);
})->with(RolSistemaEnum::cases());

it('conserva múltiples roles y sus vencimientos e ignora permisos enviados en el formulario', function (): void {
    $usuario = UsuarioInstitucional::factory()->director()->estudiante()->create(['correoInstitucional' => 'persona@uv.mx']);
    UsuarioRol::factory()->historico()->create([
        'idUsuario' => $usuario->getKey(),
        'idRol' => Rol::idPara(RolSistemaEnum::CoordinadoraSustentabilidad),
    ]);
    $this->mock(AutenticarConLdap::class)->shouldReceive('ejecutar')->once()->andReturnTrue();

    $this->post(route('acceso-institucional.iniciar'), [
        'correoInstitucional' => 'persona@uv.mx', 'password' => 'clave-de-prueba',
        'idUsuario' => 99999, 'roles' => [RolSistemaEnum::CoordinadoraSustentabilidad->value],
    ])->assertRedirectToRoute('acciones.consultar');

    Auth::forgetGuards();
    $this->get(route('acciones.formulario-registro'))->assertOk();
    $this->get(route('evaluacion.propuestas.index'))->assertForbidden();
    $this->assertAuthenticatedAs($usuario, 'web');
    expect(Auth::guard('web')->user()->tieneRol(RolSistemaEnum::Director))->toBeTrue();
    $this->assertDatabaseCount('UsuarioInstitucional', 1);
    $this->assertDatabaseCount('Rol', 3);
    $this->assertDatabaseCount('UsuarioRol', 3);
});

it('autentica sin conceder permisos cuando el usuario no tiene roles locales', function (): void {
    $usuario = UsuarioInstitucional::factory()->create(['correoInstitucional' => 'persona@uv.mx']);
    $this->mock(AutenticarConLdap::class)->shouldReceive('ejecutar')->once()->andReturnTrue();

    $this->post(route('acceso-institucional.iniciar'), [
        'correoInstitucional' => 'persona@uv.mx', 'password' => 'clave-de-prueba',
    ])->assertRedirectToRoute('acciones.consultar');

    $this->assertAuthenticatedAs($usuario, 'web');
    $this->get(route('acciones.formulario-registro'))->assertForbidden();
    $this->assertDatabaseCount('Rol', 0);
    $this->assertDatabaseCount('UsuarioRol', 0);
});

it('rechaza credenciales inválidas sin mostrar ni guardar la contraseña', function (): void {
    UsuarioInstitucional::factory()->create(['correoInstitucional' => 'persona@uv.mx']);
    $this->mock(AutenticarConLdap::class)->shouldReceive('ejecutar')->once()->andReturnFalse();

    $this->from(route('acceso-institucional.mostrar'))->post(route('acceso-institucional.iniciar'), [
        'correoInstitucional' => 'persona@uv.mx', 'password' => 'secreto-no-publicar',
    ])->assertRedirectToRoute('acceso-institucional.mostrar')
        ->assertSessionHasErrors(['correoInstitucional' => 'No fue posible iniciar sesión con estas credenciales.'])
        ->assertSessionMissingInput('password');

    $this->get(route('acceso-institucional.mostrar'))->assertOk()->assertDontSee('secreto-no-publicar');
    expect(json_encode(session()->all()))->not->toContain('secreto-no-publicar');
    $this->assertGuest('web');
    $this->assertDatabaseCount('UsuarioInstitucional', 1);
    $this->assertDatabaseCount('UsuarioRol', 0);
});

it('rechaza una identidad LDAP sin cuenta local sin crear usuarios ni roles', function (): void {
    $this->mock(AutenticarConLdap::class)->shouldReceive('ejecutar')->once()->andReturnTrue();

    $this->post(route('acceso-institucional.iniciar'), [
        'correoInstitucional' => 'sin-registro@uv.mx', 'password' => 'clave-de-prueba',
    ])->assertSessionHasErrors(['correoInstitucional' => 'No fue posible iniciar sesión con estas credenciales.']);

    $this->assertGuest('web');
    $this->assertDatabaseCount('UsuarioInstitucional', 0);
    $this->assertDatabaseCount('Rol', 0);
    $this->assertDatabaseCount('UsuarioRol', 0);
});

it('maneja indisponibilidad sin exponer detalles LDAP en la respuesta sesión o registro', function (): void {
    $this->mock(AutenticarConLdap::class)->shouldReceive('ejecutar')->once()
        ->andThrow(new RuntimeException('detalle-interno-no-publicar'));
    Log::shouldReceive('warning')->once()->with('El acceso LDAP de la UV no está disponible.');

    $this->post(route('acceso-institucional.iniciar'), [
        'correoInstitucional' => 'persona@uv.mx', 'password' => 'secreto-no-publicar',
    ])->assertSessionHasErrors(['correoInstitucional' => 'El acceso institucional no está disponible. Intenta de nuevo más tarde.'])
        ->assertSessionMissingInput('password');

    expect(json_encode(session()->all()))->not->toContain('detalle-interno-no-publicar', 'secreto-no-publicar');
    $this->assertGuest('web');
});

it('valida los datos antes de contactar LDAP', function (string $campo, mixed $valor, string $mensaje): void {
    $this->mock(AutenticarConLdap::class)->shouldNotReceive('ejecutar');
    $datos = ['correoInstitucional' => 'persona@uv.mx', 'password' => 'clave-de-prueba'];
    $datos[$campo] = $valor;

    $this->post(route('acceso-institucional.iniciar'), $datos)
        ->assertSessionHasErrors([$campo => $mensaje])
        ->assertSessionMissingInput('password');

    $this->assertGuest('web');
})->with([
    'correo obligatorio' => ['correoInstitucional', null, 'Escribe tu correo institucional.'],
    'correo como arreglo' => ['correoInstitucional', ['persona@uv.mx'], 'El correo institucional debe ser texto.'],
    'correo demasiado largo' => ['correoInstitucional', str_repeat('x', 250).'@uv.mx', 'El correo institucional no debe superar 255 caracteres.'],
    'correo inválido' => ['correoInstitucional', 'no-es-correo', 'Escribe un correo institucional válido.'],
    'dominio externo' => ['correoInstitucional', 'persona@example.test', 'Utiliza un correo institucional autorizado.'],
    'sufijo engañoso' => ['correoInstitucional', 'persona@uv.mx.example.test', 'Utiliza un correo institucional autorizado.'],
    'dominio parecido' => ['correoInstitucional', 'persona@falsouv.mx', 'Utiliza un correo institucional autorizado.'],
    'contraseña obligatoria' => ['password', null, 'Escribe tu contraseña institucional.'],
    'contraseña vacía' => ['password', '', 'Escribe tu contraseña institucional.'],
    'contraseña en blanco' => ['password', '   ', 'Escribe tu contraseña institucional.'],
    'contraseña como arreglo' => ['password', ['clave'], 'La contraseña debe ser texto.'],
    'contraseña demasiado larga' => ['password', str_repeat('x', 1025), 'La contraseña no debe superar 1024 caracteres.'],
    'contraseña con byte nulo' => ['password', "clave\0oculta", 'La contraseña contiene caracteres no admitidos.'],
]);

it('limita a cinco intentos por correo normalizado e IP antes de volver a contactar LDAP', function (): void {
    $this->mock(AutenticarConLdap::class)->shouldReceive('ejecutar')->times(5)->andReturnFalse();

    foreach (range(1, 5) as $intento) {
        $this->post(route('acceso-institucional.iniciar'), [
            'correoInstitucional' => 'Persona@UV.MX', 'password' => 'clave-de-prueba',
        ])->assertSessionHasErrors('correoInstitucional');
    }

    $this->post(route('acceso-institucional.iniciar'), [
        'correoInstitucional' => '  persona@uv.mx  ', 'password' => 'clave-de-prueba',
    ])->assertTooManyRequests();

    $this->assertGuest('web');
});

it('vuelve a mostrar el formulario después de recibir un correo como arreglo', function (): void {
    $this->mock(AutenticarConLdap::class)->shouldNotReceive('ejecutar');

    $respuesta = $this->from(route('acceso-institucional.mostrar'))->post(route('acceso-institucional.iniciar'), [
        'correoInstitucional' => ['persona@uv.mx'], 'password' => 'clave-de-prueba',
    ])->assertSessionHasErrors('correoInstitucional');
    $this->withCookie(config('session.cookie'), $respuesta->getCookie(config('session.cookie'))->getValue());

    $this->get(route('acceso-institucional.mostrar'))->assertOk()
        ->assertSee('El correo institucional debe ser texto.');
});

it('escapa HTML al recuperar un correo inválido sin volver a mostrar la contraseña', function (): void {
    $correo = '<script>alert(1)</script>@uv.mx';
    $this->mock(AutenticarConLdap::class)->shouldNotReceive('ejecutar');

    $respuesta = $this->from(route('acceso-institucional.mostrar'))->post(route('acceso-institucional.iniciar'), [
        'correoInstitucional' => $correo, 'password' => 'secreto-no-publicar',
    ])->assertSessionHasErrors('correoInstitucional');
    $this->withCookie(config('session.cookie'), $respuesta->getCookie(config('session.cookie'))->getValue());

    $this->get(route('acceso-institucional.mostrar'))->assertOk()
        ->assertSee($correo)
        ->assertDontSee($correo, false)
        ->assertDontSee('secreto-no-publicar');
});

it('limita los intentos por IP aunque se cambie de correo', function (): void {
    $this->mock(AutenticarConLdap::class)->shouldReceive('ejecutar')->times(30)->andReturnFalse();

    foreach (range(1, 30) as $intento) {
        $this->post(route('acceso-institucional.iniciar'), [
            'correoInstitucional' => 'persona'.$intento.'@uv.mx', 'password' => 'clave-de-prueba',
        ])->assertSessionHasErrors('correoInstitucional');
    }

    $this->post(route('acceso-institucional.iniciar'), [
        'correoInstitucional' => 'otra@uv.mx', 'password' => 'clave-de-prueba',
    ])->assertTooManyRequests();
});

it('conserva una sesión existente y exige cerrarla antes de cambiar de cuenta institucional', function (): void {
    $usuario = UsuarioInstitucional::factory()->create();
    $this->actingAs($usuario, 'web');
    $this->mock(AutenticarConLdap::class)->shouldNotReceive('ejecutar');

    $this->get(route('acceso-institucional.mostrar'))->assertRedirectToRoute('acciones.consultar');
    $this->post(route('acceso-institucional.iniciar'), [
        'correoInstitucional' => 'otra@uv.mx', 'password' => 'clave-de-prueba',
    ])->assertRedirectToRoute('acciones.consultar');

    $this->assertAuthenticatedAs($usuario, 'web');
});

it('rechaza el inicio institucional sin token CSRF fuera del entorno de pruebas', function (): void {
    $this->app->instance('env', 'production');
    $this->mock(AutenticarConLdap::class)->shouldNotReceive('ejecutar');

    $this->post(route('acceso-institucional.iniciar'), [
        'correoInstitucional' => 'persona@uv.mx', 'password' => 'clave-de-prueba',
    ])->assertStatus(419);

    $this->assertGuest('web');
});

it('exige HTTPS antes de mostrar el formulario o contactar LDAP', function (string $metodo): void {
    $this->mock(AutenticarConLdap::class)->shouldNotReceive('ejecutar');

    $this->{$metodo}('http://localhost/acceso-institucional', [
        'correoInstitucional' => 'persona@uv.mx', 'password' => 'clave-de-prueba',
    ])->assertForbidden();

    $this->assertGuest('web');
})->with(['get', 'post']);

it('acepta dominios adicionales solo cuando están autorizados en la configuración', function (): void {
    config(['services.uv_ldap.domains' => ['uv.mx', 'alumnos.example.test']]);
    $usuario = UsuarioInstitucional::factory()->create(['correoInstitucional' => 'persona@alumnos.example.test']);
    $this->mock(AutenticarConLdap::class)->shouldReceive('ejecutar')->once()
        ->with('persona@alumnos.example.test', 'clave-de-prueba')->andReturnTrue();

    $this->post(route('acceso-institucional.iniciar'), [
        'correoInstitucional' => 'persona@alumnos.example.test', 'password' => 'clave-de-prueba',
    ])->assertRedirectToRoute('acciones.consultar');

    $this->assertAuthenticatedAs($usuario, 'web');
});

it('redirige al visitante hacia el acceso habilitado sin modificar las restricciones de escritura', function (string $entorno, string $rutaAcceso): void {
    $this->app->instance('env', $entorno);
    $this->withSession(['_token' => 'token-institucional']);
    $this->withHeader('X-CSRF-TOKEN', 'token-institucional');

    $this->get(route('acciones.formulario-registro'))->assertRedirectToRoute($rutaAcceso);
    $this->post(route('acciones.registrar'), [])->assertForbidden();

    $this->assertGuest('web');
})->with([
    'desarrollo' => ['local', 'acceso-local.mostrar'],
    'producción' => ['production', 'acceso-institucional.mostrar'],
]);
