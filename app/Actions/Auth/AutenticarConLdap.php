<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use RuntimeException;
use SensitiveParameter;
use Throwable;

class AutenticarConLdap
{
    public function ejecutar(string $correo, #[SensitiveParameter] string $password): bool
    {
        if (! config('services.uv_ldap.enabled')) {
            throw new RuntimeException('El acceso LDAP está deshabilitado.');
        }

        // Una contraseña vacía puede producir un bind anónimo exitoso.
        if (trim($password) === '' || str_contains($password, "\0") || ! filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $uri = config('services.uv_ldap.uri');
        $servidor = is_string($uri) ? parse_url($uri) : false;
        $startTls = config('services.uv_ldap.start_tls');
        $timeout = config('services.uv_ldap.timeout');

        if (
            $servidor === false
            || ! in_array($servidor['scheme'] ?? null, ['ldap', 'ldaps'], true)
            || empty($servidor['host'])
            || preg_match('/\s/', $uri)
            || isset($servidor['user'])
            || isset($servidor['pass'])
            || isset($servidor['query'])
            || isset($servidor['fragment'])
            || ! in_array($servidor['path'] ?? '', ['', '/'], true)
            || ($servidor['scheme'] === 'ldap' && $startTls !== true)
            || ! is_int($timeout) || $timeout < 1 || $timeout > 30
        ) {
            throw new RuntimeException('La configuración LDAP debe utilizar TLS y un tiempo de espera de 1 a 30 segundos.');
        }

        if (! extension_loaded('ldap')) {
            throw new RuntimeException('La extensión LDAP de PHP no está disponible.');
        }

        $conexion = null;

        try {
            // PHP requiere configurar TLS globalmente antes de crear la conexión.
            if (! @ldap_set_option(null, LDAP_OPT_X_TLS_REQUIRE_CERT, LDAP_OPT_X_TLS_DEMAND)) {
                throw new RuntimeException('No fue posible exigir la validación del certificado LDAP.');
            }

            $certificado = config('services.uv_ldap.ca_cert');

            if ($certificado !== null && $certificado !== '') {
                if (! is_string($certificado) || ! is_file($certificado) || ! is_readable($certificado) || ! @ldap_set_option(null, LDAP_OPT_X_TLS_CACERTFILE, $certificado)) {
                    throw new RuntimeException('No fue posible configurar la autoridad certificadora LDAP.');
                }
            }

            $conexion = @ldap_connect($uri);

            if ($conexion === false) {
                throw new RuntimeException('No fue posible preparar la conexión LDAP.');
            }

            foreach ([
                LDAP_OPT_PROTOCOL_VERSION => 3,
                LDAP_OPT_REFERRALS => 0,
                LDAP_OPT_NETWORK_TIMEOUT => $timeout,
                LDAP_OPT_TIMEOUT => $timeout,
            ] as $opcion => $valor) {
                if (! @ldap_set_option($conexion, $opcion, $valor)) {
                    throw new RuntimeException('No fue posible configurar la conexión LDAP.');
                }
            }

            if ($servidor['scheme'] === 'ldap' && ! @ldap_start_tls($conexion)) {
                throw new RuntimeException('No fue posible establecer TLS con LDAP.');
            }

            $autenticado = @ldap_bind($conexion, $correo, $password);

            if (! $autenticado && ldap_errno($conexion) !== 49) {
                throw new RuntimeException('El servidor LDAP no pudo completar la autenticación.');
            }

            return $autenticado;
        } catch (Throwable) {
            // No propagar mensajes ni trazas de la biblioteca LDAP con datos de acceso.
            throw new RuntimeException('El servicio LDAP no está disponible.');
        } finally {
            if ($conexion !== null && $conexion !== false) {
                try {
                    @ldap_unbind($conexion);
                } catch (Throwable) {
                    // Un error al cerrar no debe ocultar el resultado de la autenticación.
                }
            }
        }
    }
}
