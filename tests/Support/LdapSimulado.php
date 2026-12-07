<?php

declare(strict_types=1);

namespace Tests\Support {
    use Closure;
    use stdClass;
    use Throwable;

    final class LdapSimulado
    {
        public static bool $extensionDisponible = true;

        /** @var array<string, mixed> */
        public static array $respuestas = [];

        /** @var list<array{0: string, 1: array}> */
        public static array $llamadas = [];

        public static function reiniciar(): void
        {
            self::$extensionDisponible = true;
            self::$respuestas = [];
            self::$llamadas = [];
        }

        public static function invocar(string $funcion, array $argumentos): mixed
        {
            $separador = strrpos($funcion, '\\');
            $funcion = $separador === false ? $funcion : substr($funcion, $separador + 1);
            self::$llamadas[] = [$funcion, $argumentos];
            $respuesta = self::$respuestas[$funcion] ?? match ($funcion) {
                'ldap_connect' => new stdClass,
                'ldap_errno' => 49,
                default => true,
            };

            if ($respuesta instanceof Throwable) {
                throw $respuesta;
            }

            return $respuesta instanceof Closure ? $respuesta(...$argumentos) : $respuesta;
        }
    }
}

// Dobles limitados al namespace de la acción; nunca abren sockets ni requieren ext-ldap.

namespace App\Actions\Auth {
    use SensitiveParameter;
    use Tests\Support\LdapSimulado;

    const LDAP_OPT_PROTOCOL_VERSION = 1;
    const LDAP_OPT_REFERRALS = 2;
    const LDAP_OPT_NETWORK_TIMEOUT = 3;
    const LDAP_OPT_TIMEOUT = 4;
    const LDAP_OPT_X_TLS_REQUIRE_CERT = 5;
    const LDAP_OPT_X_TLS_DEMAND = 6;
    const LDAP_OPT_X_TLS_CACERTFILE = 7;

    function extension_loaded(string $extension): bool
    {
        return $extension === 'ldap' ? LdapSimulado::$extensionDisponible : \extension_loaded($extension);
    }

    function ldap_set_option(?object $conexion, int $opcion, mixed $valor): bool
    {
        return LdapSimulado::invocar(__FUNCTION__, func_get_args());
    }

    function ldap_connect(string $uri): object|false
    {
        return LdapSimulado::invocar(__FUNCTION__, func_get_args());
    }

    function ldap_start_tls(object $conexion): bool
    {
        return LdapSimulado::invocar(__FUNCTION__, func_get_args());
    }

    function ldap_bind(object $conexion, string $correo, #[SensitiveParameter] string $password): bool
    {
        return LdapSimulado::invocar(__FUNCTION__, func_get_args());
    }

    function ldap_errno(object $conexion): int
    {
        return LdapSimulado::invocar(__FUNCTION__, func_get_args());
    }

    function ldap_unbind(object $conexion): bool
    {
        return LdapSimulado::invocar(__FUNCTION__, func_get_args());
    }
}
