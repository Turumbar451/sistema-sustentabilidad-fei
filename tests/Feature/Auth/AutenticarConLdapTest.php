<?php

declare(strict_types=1);

use const App\Actions\Auth\LDAP_OPT_NETWORK_TIMEOUT;
use const App\Actions\Auth\LDAP_OPT_PROTOCOL_VERSION;
use const App\Actions\Auth\LDAP_OPT_REFERRALS;
use const App\Actions\Auth\LDAP_OPT_TIMEOUT;
use const App\Actions\Auth\LDAP_OPT_X_TLS_CACERTFILE;
use const App\Actions\Auth\LDAP_OPT_X_TLS_DEMAND;
use const App\Actions\Auth\LDAP_OPT_X_TLS_REQUIRE_CERT;

use App\Actions\Auth\AutenticarConLdap;
use Tests\Support\LdapSimulado;

require_once __DIR__.'/../../Support/LdapSimulado.php';

beforeEach(function (): void {
    config([
        'services.uv_ldap.enabled' => true,
        'services.uv_ldap.uri' => 'ldap://ldap.example.test:389',
        'services.uv_ldap.start_tls' => true,
        'services.uv_ldap.timeout' => 5,
        'services.uv_ldap.ca_cert' => null,
    ]);
    LdapSimulado::reiniciar();
});

afterEach(function (): void {
    LdapSimulado::reiniciar();
});

it('establece TLS con certificado validado antes del bind y cierra la conexión', function (): void {
    expect((new AutenticarConLdap)->ejecutar('persona@uv.mx', ' clave sin recortar '))->toBeTrue();

    $funciones = array_column(LdapSimulado::$llamadas, 0);
    expect($funciones[0])->toBe('ldap_set_option');
    expect(LdapSimulado::$llamadas[0][1])->toBe([null, LDAP_OPT_X_TLS_REQUIRE_CERT, LDAP_OPT_X_TLS_DEMAND]);
    expect(array_search('ldap_start_tls', $funciones))->toBeLessThan(array_search('ldap_bind', $funciones));
    expect(end($funciones))->toBe('ldap_unbind');

    $opciones = [];
    foreach (LdapSimulado::$llamadas as [$funcion, $argumentos]) {
        if ($funcion === 'ldap_set_option' && $argumentos[0] !== null) {
            $opciones[$argumentos[1]] = $argumentos[2];
        }
        if ($funcion === 'ldap_bind') {
            expect(array_slice($argumentos, 1))->toBe(['persona@uv.mx', ' clave sin recortar ']);
        }
    }

    expect($opciones)->toBe([
        LDAP_OPT_PROTOCOL_VERSION => 3,
        LDAP_OPT_REFERRALS => 0,
        LDAP_OPT_NETWORK_TIMEOUT => 5,
        LDAP_OPT_TIMEOUT => 5,
    ]);
});

it('utiliza LDAPS con certificado validado sin solicitar StartTLS adicional', function (): void {
    config(['services.uv_ldap.uri' => 'ldaps://ldap.example.test:636', 'services.uv_ldap.start_tls' => false]);

    expect((new AutenticarConLdap)->ejecutar('persona@uv.mx', 'clave'))->toBeTrue();
    expect(array_column(LdapSimulado::$llamadas, 0))->not->toContain('ldap_start_tls');
    expect(LdapSimulado::$llamadas[0][1])->toBe([null, LDAP_OPT_X_TLS_REQUIRE_CERT, LDAP_OPT_X_TLS_DEMAND]);
});

it('configura la CA indicada antes de crear la conexión', function (): void {
    config(['services.uv_ldap.ca_cert' => __FILE__]);

    expect((new AutenticarConLdap)->ejecutar('persona@uv.mx', 'clave'))->toBeTrue();
    expect(LdapSimulado::$llamadas[1])->toBe(['ldap_set_option', [null, LDAP_OPT_X_TLS_CACERTFILE, __FILE__]]);
    expect(LdapSimulado::$llamadas[2][0])->toBe('ldap_connect');
});

it('rechaza entradas que podrían producir autenticación anónima sin contactar LDAP', function (string $correo, string $password): void {
    expect((new AutenticarConLdap)->ejecutar($correo, $password))->toBeFalse();
    expect(LdapSimulado::$llamadas)->toBe([]);
})->with([
    'contraseña vacía' => ['persona@uv.mx', ''],
    'contraseña en blanco' => ['persona@uv.mx', '   '],
    'contraseña con byte nulo' => ['persona@uv.mx', "clave\0oculta"],
    'correo vacío' => ['', 'clave'],
    'correo inválido' => ['no-es-correo', 'clave'],
]);

it('rechaza una configuración insegura antes de contactar LDAP', function (array $configuracion): void {
    config($configuracion);

    expect(fn () => (new AutenticarConLdap)->ejecutar('persona@uv.mx', 'clave'))->toThrow(RuntimeException::class);
    expect(LdapSimulado::$llamadas)->toBe([]);
})->with([
    'deshabilitado' => [['services.uv_ldap.enabled' => false]],
    'URI ausente' => [['services.uv_ldap.uri' => '']],
    'URI no textual' => [['services.uv_ldap.uri' => null]],
    'IP sin esquema' => [['services.uv_ldap.uri' => '148.226.12.10']],
    'esquema distinto de LDAP' => [['services.uv_ldap.uri' => 'https://ldap.example.test']],
    'LDAP sin cifrado' => [['services.uv_ldap.start_tls' => false]],
    'credenciales en URI' => [['services.uv_ldap.uri' => 'ldaps://persona:clave@ldap.example.test']],
    'varios servidores' => [['services.uv_ldap.uri' => 'ldaps://ldap.example.test ldap://inseguro.example.test']],
    'consulta en URI' => [['services.uv_ldap.uri' => 'ldaps://ldap.example.test?consulta']],
    'timeout ilimitado' => [['services.uv_ldap.timeout' => 0]],
    'timeout excesivo' => [['services.uv_ldap.timeout' => 31]],
]);

it('maneja la extensión ausente sin intentar abrir una conexión', function (): void {
    LdapSimulado::$extensionDisponible = false;

    expect(fn () => (new AutenticarConLdap)->ejecutar('persona@uv.mx', 'clave'))
        ->toThrow(RuntimeException::class, 'La extensión LDAP de PHP no está disponible.');
    expect(LdapSimulado::$llamadas)->toBe([]);
});

it('rechaza un fallo de TLS u opciones antes de enviar credenciales y cierra la conexión', function (string $fallo): void {
    if ($fallo === 'tls') {
        LdapSimulado::$respuestas['ldap_start_tls'] = false;
    } else {
        $opcionFallida = $fallo === 'certificado' ? LDAP_OPT_X_TLS_REQUIRE_CERT : LDAP_OPT_NETWORK_TIMEOUT;
        LdapSimulado::$respuestas['ldap_set_option'] = static fn (?object $conexion, int $opcion): bool => $opcion !== $opcionFallida;
    }

    expect(fn () => (new AutenticarConLdap)->ejecutar('persona@uv.mx', 'clave'))->toThrow(RuntimeException::class);
    $funciones = array_column(LdapSimulado::$llamadas, 0);
    expect($funciones)->not->toContain('ldap_bind');
    if ($fallo === 'certificado') {
        expect($funciones)->not->toContain('ldap_connect');
    } else {
        expect(end($funciones))->toBe('ldap_unbind');
    }
})->with(['tls', 'certificado', 'timeout']);

it('rechaza una CA inexistente antes de abrir la conexión', function (): void {
    config(['services.uv_ldap.ca_cert' => __DIR__.'/ca-inexistente.pem']);

    expect(fn () => (new AutenticarConLdap)->ejecutar('persona@uv.mx', 'clave'))->toThrow(RuntimeException::class);
    expect(array_column(LdapSimulado::$llamadas, 0))->not->toContain('ldap_connect', 'ldap_bind');
});

it('maneja un fallo al preparar la conexión sin bind ni cierre de una conexión inexistente', function (): void {
    LdapSimulado::$respuestas['ldap_connect'] = false;

    expect(fn () => (new AutenticarConLdap)->ejecutar('persona@uv.mx', 'clave'))->toThrow(RuntimeException::class);
    expect(array_column(LdapSimulado::$llamadas, 0))->not->toContain('ldap_bind', 'ldap_unbind');
});

it('rechaza credenciales inválidas y cierra la conexión', function (): void {
    LdapSimulado::$respuestas['ldap_bind'] = false;

    expect((new AutenticarConLdap)->ejecutar('persona@uv.mx', 'clave'))->toBeFalse();
    $funciones = array_column(LdapSimulado::$llamadas, 0);
    expect($funciones)->toContain('ldap_errno');
    expect(end($funciones))->toBe('ldap_unbind');
});

it('distingue un fallo del servidor y no propaga detalles de la biblioteca LDAP', function (bool $excepcion): void {
    LdapSimulado::$respuestas['ldap_bind'] = $excepcion ? new ValueError('secreto-no-publicar') : false;
    LdapSimulado::$respuestas['ldap_errno'] = 81;

    try {
        (new AutenticarConLdap)->ejecutar('persona@uv.mx', 'secreto-no-publicar');
        $this->fail('Se esperaba un error de disponibilidad.');
    } catch (RuntimeException $error) {
        expect($error->getMessage())->toBe('El servicio LDAP no está disponible.');
        expect($error->getPrevious())->toBeNull();
    }

    $funciones = array_column(LdapSimulado::$llamadas, 0);
    expect(end($funciones))->toBe('ldap_unbind');
})->with([false, true]);

it('conserva el resultado del bind aunque la biblioteca falle al cerrar', function (bool $autenticado): void {
    LdapSimulado::$respuestas['ldap_bind'] = $autenticado;
    LdapSimulado::$respuestas['ldap_unbind'] = new ValueError('cierre-fallido');

    expect((new AutenticarConLdap)->ejecutar('persona@uv.mx', 'clave'))->toBe($autenticado);
    $funciones = array_column(LdapSimulado::$llamadas, 0);
    expect(end($funciones))->toBe('ldap_unbind');
})->with([false, true]);
