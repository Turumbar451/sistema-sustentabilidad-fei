# Sistema web para la gestión de iniciativas de sustentabilidad en la FEI

Proyecto de trabajo recepcional orientado a apoyar el registro, evaluación y consulta de iniciativas de sustentabilidad de la Facultad de Estadística e Informática (FEI).

## Tecnologías

- Laravel 13 y PHP 8.5
- MySQL
- Blade, Tailwind CSS y JavaScript
- Composer y npm
- Pest sobre PHPUnit para pruebas automatizadas

## Iteración 1: registro y evaluación de propuestas

- **CU-01:** Acceso local temporal con perfiles e integración LDAP institucional opcional, pendiente de validación con la UV.
- **CU-02:** Registro de propuestas de acciones de sustentabilidad.
- **CU-03:** Evaluación y dictamen de propuestas.
- **CU-04:** Consulta del catálogo público de acciones de sustentabilidad.

### Requisitos

Se requiere PHP 8.5 con la extensión `pdo_mysql`, Composer, Node.js/npm y MySQL. El proyecto utiliza Laravel 13.

### Instalación y ejecución local

1. Clonar el repositorio y entrar en la carpeta del proyecto.

    ```powershell
    git clone URL_DEL_REPOSITORIO
    cd sistema-sustentabilidad-fei
    ```

2. Instalar dependencias y crear la configuración local.

    ```powershell
    composer install
    npm install
    Copy-Item .env.example .env
    php artisan key:generate
    ```

3. Configurar en `.env` la conexión MySQL (`DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD`). Crear previamente la base de datos de desarrollo y mantener `APP_ENV=local` para habilitar el acceso temporal.

    La configuración de referencia de `.env.example` utiliza sesiones y caché en archivos y ejecuta las tareas de forma síncrona:

    ```dotenv
    SESSION_DRIVER=file
    CACHE_STORE=file
    QUEUE_CONNECTION=sync
    ```

4. Ejecutar las migraciones y los seeders de datos iniciales, compilar los recursos y arrancar la aplicación.

    ```powershell
    php artisan migrate --seed
    npm run build
    php artisan serve
    ```

5. Abrir `http://localhost:8000` para consultar el catálogo y `/acceso-local` para seleccionar una cuenta de desarrollo. Los seeders proporcionan las cuentas y los catálogos necesarios para el flujo.

### Perfiles locales y permisos

El acceso local permite iniciar una sesión persistente con una cuenta existente, sin contraseña ni llamadas a servicios institucionales. Las cuentas disponibles después de ejecutar los seeders son:

| Perfil                        | Identificador | Alcance en la iteración                                                                                                         |
| ----------------------------- | ------------- | ------------------------------------------------------------------------------------------------------------------------------- |
| `Estudiante`                  | `S20260001`   | Consulta pública, registro, «Mis propuestas» y edición de sus propias propuestas pendientes o con correcciones solicitadas.     |
| `Maestro`                     | `M0001`       | Consulta pública, registro, «Mis propuestas» y edición de sus propias propuestas pendientes o con correcciones solicitadas.     |
| `CoordinadoraSustentabilidad` | `P0001`       | Consulta pública, registro con aprobación directa, «Mis propuestas», bandeja y detalle de evaluación, y dictamen de propuestas. |
| `Director`                    | `P0002`       | Consulta del catálogo y de los detalles públicos. No tiene acceso al registro, «Mis propuestas», edición ni evaluación.         |

### Flujos cubiertos

1. **Acceso local:** seleccionar una cuenta en `/acceso-local` inicia la sesión de desarrollo. Esta ruta solo está disponible en el entorno `local`; fuera de él responde con 404.
2. **Consulta pública:** `/` muestra el catálogo de acciones publicadas, con las más recientes primero y nueve acciones por página; `/acciones/{id}` muestra el detalle de una acción publicada. Una propuesta pendiente, rechazada o con correcciones solicitadas no se publica y su detalle público responde con 404.
3. **Registro y seguimiento:** Estudiante y Maestro registran en `/acciones/registrar`. La propuesta queda en `PendienteDeRevision`, se crea su historial inicial y aparece en `/mis-propuestas`, con acceso privado del solicitante a su detalle. Las propuestas registradas por la Coordinadora quedan en `Aprobada` y se publican directamente. Los nuevos registros comparten una numeración de folios basada en `idAccion`, con al menos tres dígitos (`001`, `012`, `999`, `1000`), sin prefijo ni reinicio anual. Los folios anteriores conservan su valor. Al usar el autoincremento de la base de datos, pueden quedar saltos si se revierte una transacción.
4. **Evaluación:** la Coordinadora consulta `/evaluacion/propuestas` y el detalle de evaluación. Solo puede dictaminar propuestas en `PendienteDeRevision`, eligiendo `Aprobada`, `CorreccionesSolicitadas` o `Rechazada`; cada dictamen requiere motivo y registra estado, responsable, fecha y comentario en `HistorialEstadoAccion`. En `CorreccionesSolicitadas` puede consultar el seguimiento, pero debe esperar a que el solicitante corrija y reenvíe la propuesta para emitir otro dictamen.
5. **Edición y corrección:** Estudiante y Maestro pueden editar únicamente sus propias propuestas en `PendienteDeRevision` o `CorreccionesSolicitadas`. El formulario muestra las observaciones de evaluación. Al guardar una propuesta con correcciones solicitadas, vuelve a `PendienteDeRevision` y agrega el reenvío al historial, conservando los registros anteriores. Una propuesta pendiente conserva su estado al editarse.
6. **Publicación:** tras aprobar la propuesta reenviada, esta aparece en el catálogo y su detalle público queda disponible. Las propuestas aprobadas ya no pueden editarse desde el flujo del solicitante.

### Autenticación institucional por LDAP (opcional)

La integración utiliza la extensión nativa `ldap` de PHP, sin paquetes nuevos. El acceso en `/acceso-institucional` está **deshabilitado por defecto**: requiere habilitación explícita y responde con 404 mientras esté deshabilitado. El acceso local y el catálogo funcionan sin esa extensión y sin conectividad con la UV.

Los usuarios pueden acceder al sistema desde cualquier red mediante el sitio web público por HTTPS. Es el servidor que ejecuta Laravel quien se comunica con el directorio LDAP; el navegador del usuario no se conecta directamente a `148.226.12.10`. En desarrollo, ese servidor es la computadora donde se ejecuta `php artisan serve`; en producción es el servidor de alojamiento. Solo este último necesita una ruta de red autorizada hacia LDAP, que debe acordarse con la UV. No se requiere que cada usuario esté en la red UV o tenga una VPN. Un timeout desde un equipo no demuestra que el servicio esté limitado a la intranet.

El fragmento proporcionado es viable como base para un bind con correo (UPN), pero no debe ejecutarse literalmente: no protege el transporte, no valida los datos, no establece tiempos de espera ni cierra la conexión. Además, `ldap_connect()` solo prepara los parámetros; no comprueba la disponibilidad del servidor. Se utiliza la firma con una URI completa, compatible con PHP 8.5; la firma separada de host y puerto está obsoleta desde PHP 8.3. Una contraseña vacía se rechaza antes del bind porque puede permitir autenticación anónima. Véanse los manuales de [ldap_connect](https://www.php.net/manual/en/function.ldap-connect.php), [ldap_bind](https://www.php.net/manual/en/function.ldap-bind.php) y [opciones LDAP](https://www.php.net/manual/en/function.ldap-set-option.php).

#### Requisitos antes de habilitar

1. Confirmar con la UV que `148.226.12.10` sigue siendo el servidor autorizado, que la red de despliegue tiene acceso y que admite **LDAPS o StartTLS**. El fragmento no permite asegurar estas condiciones. Solicitar el nombre DNS que coincida con el certificado y la CA correspondiente; no sustituirlo por la IP si el certificado no la incluye.
2. Habilitar `ext-ldap` en PHP 8.5 tanto para el servidor web como para CLI cuando corresponda. Verificar con `php --ri ldap`. Esta integración no instala ni habilita extensiones del sistema.
3. Servir el formulario por **HTTPS**, incluido el desarrollo cuando se use LDAP real. El controlador rechaza HTTP con 403. En despliegue, configurar cookies de sesión seguras (`SESSION_SECURE_COOKIE=true`) y, si existe un proxy, su reconocimiento correcto de HTTPS. El acceso demo `/acceso-local` conserva su funcionamiento habitual.
4. Registrar previamente al usuario en `UsuarioInstitucional` con el correo que la UV acepta para el bind. Administrar sus permisos mediante los roles locales existentes. Las cuentas demo del seeder no se convierten automáticamente en cuentas institucionales reales.

La configuración se encuentra en `config/services.php`, en `uv_ldap`. Las variables de entorno se escriben en mayúsculas: `UV_LDAP_ENABLED`, no `uv_ldap_enabled`. El bloque de referencia está en `.env.example`; al configurar el entorno local, agregarlo al `.env` existente sin reemplazar las demás opciones. No copiar `.env.example` completo sobre un `.env` ya configurado.

El formulario está en `resources/views/auth/acceso-institucional.blade.php`, con ruta `/acceso-institucional`. Cuando `UV_LDAP_ENABLED=false` o no está definida, el botón institucional no se muestra y la ruta devuelve 404. Con `UV_LDAP_ENABLED=true`, aparece el botón y el formulario requiere HTTPS; cambiar la bandera por sí solo no verifica la conexión con la UV. Después de cambiar variables en desarrollo, ejecutar `php artisan config:clear` para descartar una configuración anterior en caché.

Proporcionar las siguientes variables mediante `.env`, el entorno del proceso o la configuración del servidor. El correo y la contraseña de cada usuario se escriben únicamente en el formulario, no en estas variables:

| Variable | Valor predeterminado | Uso |
| --- | --- | --- |
| `UV_LDAP_ENABLED` | `false` | Habilitar con `true` después de comprobar los requisitos. |
| `UV_LDAP_URI` | Vacío | URI confirmada por la UV, `ldaps://nombre-dns:636` o `ldap://nombre-dns:389`. No admite credenciales ni múltiples servidores en la URI. |
| `UV_LDAP_START_TLS` | `true` | Obligatorio para `ldap://`; con `ldaps://` ya se cifra desde el inicio y no se solicita StartTLS adicional. |
| `UV_LDAP_TIMEOUT` | `5` | Tiempo de espera de red y operación, en segundos; intervalo permitido de 1 a 30. |
| `UV_LDAP_CA_CERT` | Sin valor | Ruta de un archivo PEM de CA confiable, legible por PHP. Sin valor se utiliza la confianza del cliente LDAP del sistema. |
| `UV_LDAP_DOMAINS` | `uv.mx` | Dominios exactos separados por comas. Agregar otros únicamente después de confirmarlos con la UV. |

Después de cambiar la configuración de despliegue, regenerar su caché mediante `php artisan config:cache` y reiniciar los procesos PHP persistentes. La validación del certificado siempre se exige; no existe un modo de enviar credenciales por LDAP sin cifrado ni se continúa si falla TLS.

#### Sesión y permisos

El controlador valida y normaliza el correo, conserva la contraseña sin recortarla y solicita el bind a `AutenticarConLdap`. Solo después de un bind correcto busca `UsuarioInstitucional.correoInstitucional`. Si la cuenta existe, inicia sesión con el guard `web` y regenera su identificador, conforme a la [autenticación manual de Laravel](https://laravel.com/docs/13.x/authentication#authenticate-a-user-instance). Se reutiliza el cierre de sesión existente.

LDAP valida la identidad; los permisos siguen dependiendo exclusivamente de `UsuarioRol` y `rolesVigentes`. No se crean usuarios ni roles, no se deducen perfiles del correo y no se necesitan migraciones ni columnas de contraseña. Un usuario sin roles puede autenticarse, pero conserva las restricciones actuales sobre propuestas y evaluación.

En desarrollo, las páginas privadas siguen conduciendo al visitante al acceso local. Fuera de desarrollo, con LDAP habilitado, las consultas GET protegidas lo redirigen al acceso institucional por HTTPS. Las operaciones de escritura y los accesos de usuarios sin permisos conservan su rechazo.

Una contraseña incorrecta y una identidad sin registro local producen el mismo mensaje genérico. Los errores de red, configuración o extensión ausente muestran indisponibilidad, sin incluir detalles LDAP. La contraseña no se guarda en base de datos, sesión, entradas antiguas del formulario ni registros. Se limitan los intentos a cinco por minuto por correo normalizado e IP y a treinta por minuto por IP. La conexión se cierra tanto en éxito como en fallo; no hay acceso demo automático si LDAP falla.

La conexión real, el certificado, los dominios y las credenciales de la UV deben verificarse desde su red autorizada antes de activar el servicio. Las pruebas automatizadas simulan LDAP y nunca necesitan ese servidor ni contraseñas reales.

### Pruebas automatizadas

Las pruebas utilizan una base de datos MySQL independiente de la base de desarrollo.

1. Crear previamente una base de datos exclusiva para pruebas.
2. Crear `.env.testing` a partir de `.env` y cambiar `APP_ENV=testing` y `DB_DATABASE` por el nombre de esa base. Mantener las credenciales locales correspondientes y `SESSION_DRIVER=file`.
3. Ejecutar primero el flujo integrado y después la suite completa:

    ```powershell
    php artisan test tests/Feature/Iteracion1/FlujoCompletoSustentabilidadTest.php
    php artisan test
    ```

`FlujoCompletoSustentabilidadTest.php` consolida el acceso local multiperfil, los permisos y el ciclo de registro, evaluación, correcciones, reenvío y aprobación pública, sin depender de servicios de la UV. Las pruebas preparan los datos que necesitan en la base de pruebas.

Para verificar la integración LDAP sin conexiones de red, ejecutar:

```powershell
php artisan test tests/Feature/Auth/AccesoInstitucionalTest.php tests/Feature/Auth/AutenticarConLdapTest.php
```

Estas pruebas cubren el inicio de sesión con los cuatro perfiles, los roles múltiples e históricos, el rechazo de usuarios no registrados, la validación y confidencialidad de los datos, HTTPS, CSRF, los límites de intentos y los fallos de extensión, certificado, TLS y conexión. `phpunit.xml` fuerza LDAP deshabilitado por defecto, incluso si el proceso tiene `UV_LDAP_ENABLED=true`; las pruebas institucionales lo habilitan solo mediante configuración simulada. Los dobles de funciones LDAP se cargan exclusivamente desde `tests/Support/LdapSimulado.php`; no forman parte de la aplicación.

Para ejecutar una prueba o clase específica:

```powershell
php artisan test --filter=NombreDeLaPrueba
```

Para aplicar el formato de PHP al archivo de prueba de cierre:

```powershell
php vendor/bin/pint tests/Feature/Iteracion1/FlujoCompletoSustentabilidadTest.php
```

### Cancelación de propuestas

Desde el detalle de «Mis propuestas», el estudiante o maestro propietario puede abrir «Cancelar propuesta» y confirmar la cancelación mientras esté en «Pendiente de revisión» o «Correcciones solicitadas». La propuesta pasa a «Cancelada» y conserva sus datos, evidencias e historial, con la fecha y el responsable de la cancelación. Ya no puede editarse, reenviarse, dictaminarse ni publicarse.

El estado se incorpora al catálogo existente mediante el seeder de catálogos y también al cancelar por primera vez; no requiere migraciones ni ejecutar nuevamente los datos demo.

## Base de datos

El esquema contiene nueve tablas del dominio: `UsuarioInstitucional`, `Rol`, `UsuarioRol`, `EjeTrabajo`, `EstadoAccion`, `AccionSustentabilidad`, `HistorialEstadoAccion`, `Evidencia` y `Participacion`. Laravel conserva además su tabla técnica `migrations`.

Sesiones y caché usan archivos. Si ya existe una configuración local, establecer `SESSION_DRIVER=file`, `CACHE_STORE=file` y `QUEUE_CONNECTION=sync`; no se requieren las tablas `sessions`, `cache` ni `jobs`.

## Organización MVC

El controlador coordina las peticiones y devuelve las vistas o redirecciones. Las consultas y las operaciones del dominio se ejecutan a través de los modelos; el registro se coordina con `RegistrarPropuesta`, sin dependencias de Blade ni respuestas HTTP.

- `app/Builders/AccionSustentabilidadBuilder.php`: reúne las consultas Eloquent del catálogo, las propuestas del solicitante y la bandeja de evaluación. El catálogo utiliza un orden fijo por fecha de registro descendente.
- `app/Models/AccionSustentabilidad.php`: define atributos, relaciones y operaciones del dominio; ofrece consultas completas o paginadas utilizando su Builder.
- `app/Actions/AccionSustentabilidad/RegistrarPropuesta.php`: coordina el registro, la elección del estado inicial, el historial y las evidencias dentro de una transacción; elimina los archivos nuevos si la operación falla.
- `app/Actions/Auth/AutenticarConLdap.php`: encapsula únicamente el bind institucional y su conexión segura. `AccesoInstitucionalController` coordina la validación, la búsqueda del usuario local y la sesión; los roles y el guard existentes se conservan.

## Seguridad

No versionar `.env`, `.env.testing` ni otras credenciales. El archivo `.env.example` debe contener únicamente valores de referencia, nunca contraseñas o secretos reales.
