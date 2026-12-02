# Sistema web para la gestión de iniciativas de sustentabilidad en la FEI

Proyecto de trabajo recepcional orientado a apoyar el registro, evaluación y consulta de iniciativas de sustentabilidad de la Facultad de Estadística e Informática (FEI).

## Tecnologías

- Laravel 13 y PHP 8.5
- MySQL
- Blade, Tailwind CSS y JavaScript
- Composer y npm
- Pest sobre PHPUnit para pruebas automatizadas

## Iteración 1: registro y evaluación de propuestas

- **CU-01:** Acceso local temporal con perfiles; la autenticación institucional vía API de la UV está pendiente.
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

El acceso local permite iniciar una sesión persistente con una cuenta existente, sin contraseña ni llamadas a la API institucional. Las cuentas disponibles después de ejecutar los seeders son:

| Perfil                        | Identificador | Alcance en la iteración                                                                                                         |
| ----------------------------- | ------------- | ------------------------------------------------------------------------------------------------------------------------------- |
| `Estudiante`                  | `S20260001`   | Consulta pública, registro, «Mis propuestas» y edición de sus propias propuestas pendientes o con correcciones solicitadas.     |
| `Maestro`                     | `M0001`       | Consulta pública, registro, «Mis propuestas» y edición de sus propias propuestas pendientes o con correcciones solicitadas.     |
| `CoordinadoraSustentabilidad` | `P0001`       | Consulta pública, registro con aprobación directa, «Mis propuestas», bandeja y detalle de evaluación, y dictamen de propuestas. |
| `Director`                    | `P0002`       | Consulta del catálogo y de los detalles públicos. No tiene acceso al registro, «Mis propuestas», edición ni evaluación.         |

### Flujos cubiertos

1. **Acceso local:** seleccionar una cuenta en `/acceso-local` inicia la sesión de desarrollo. Esta ruta solo está disponible en el entorno `local`; fuera de él responde con 404.
2. **Consulta pública:** `/` muestra el catálogo de acciones publicadas, con las más recientes primero y nueve acciones por página; `/acciones/{id}` muestra el detalle de una acción publicada. Una propuesta pendiente, rechazada o con correcciones solicitadas no se publica y su detalle público responde con 404.
3. **Registro y seguimiento:** Estudiante y Maestro registran en `/acciones/registrar`. La propuesta queda en `PendienteDeRevision`, se crea su historial inicial y aparece en `/mis-propuestas`, con acceso privado del solicitante a su detalle. Las propuestas registradas por la Coordinadora quedan en `Aprobada` y se publican directamente.
4. **Evaluación:** la Coordinadora consulta `/evaluacion/propuestas` y el detalle de evaluación. Puede dictaminar `Aprobada`, `CorreccionesSolicitadas` o `Rechazada`; cada dictamen requiere motivo y registra estado, responsable, fecha y comentario en `HistorialEstadoAccion`.
5. **Edición y corrección:** Estudiante y Maestro pueden editar únicamente sus propias propuestas en `PendienteDeRevision` o `CorreccionesSolicitadas`. El formulario muestra las observaciones de evaluación. Al guardar una propuesta con correcciones solicitadas, vuelve a `PendienteDeRevision` y agrega el reenvío al historial, conservando los registros anteriores. Una propuesta pendiente conserva su estado al editarse.
6. **Publicación:** tras aprobar la propuesta reenviada, esta aparece en el catálogo y su detalle público queda disponible. Las propuestas aprobadas ya no pueden editarse desde el flujo del solicitante.

<!-- ### Autenticación institucional pendiente

La integración con la API de la Universidad Veracruzana (UV) queda fuera del cierre de esta iteración. El acceso local permite verificar el flujo y los permisos con las cuentas sembradas, pero no valida credenciales institucionales ni consulta servicios externos. La autenticación de sesión utiliza `UsuarioInstitucional`, sin columnas locales de contraseña o token de recuerdo. -->

### Pruebas automatizadas

Las pruebas utilizan una base de datos MySQL independiente de la base de desarrollo.

1. Crear previamente una base de datos exclusiva para pruebas.
2. Crear `.env.testing` a partir de `.env` y cambiar `APP_ENV=testing` y `DB_DATABASE` por el nombre de esa base. Mantener las credenciales locales correspondientes y `SESSION_DRIVER=file`.
3. Ejecutar primero el flujo integrado y después la suite completa:

    ```powershell
    php artisan test tests/Feature/Iteracion1/FlujoCompletoSustentabilidadTest.php
    php artisan test
    ```

`FlujoCompletoSustentabilidadTest.php` consolida el acceso local multiperfil, los permisos y el ciclo de registro, evaluación, correcciones, reenvío y aprobación pública, sin depender de la API de la UV. Las pruebas preparan los datos que necesitan en la base de pruebas.

Para ejecutar una prueba o clase específica:

```powershell
php artisan test --filter=NombreDeLaPrueba
```

Para aplicar el formato de PHP al archivo de prueba de cierre:

```powershell
php vendor/bin/pint tests/Feature/Iteracion1/FlujoCompletoSustentabilidadTest.php
```

## Base de datos

El esquema contiene nueve tablas del dominio: `UsuarioInstitucional`, `Rol`, `UsuarioRol`, `EjeTrabajo`, `EstadoAccion`, `AccionSustentabilidad`, `HistorialEstadoAccion`, `Evidencia` y `Participacion`. Laravel conserva además su tabla técnica `migrations`.

Sesiones y caché usan archivos. Si ya existe una configuración local, establecer `SESSION_DRIVER=file`, `CACHE_STORE=file` y `QUEUE_CONNECTION=sync`; no se requieren las tablas `sessions`, `cache` ni `jobs`.

## Organización MVC

El controlador coordina las peticiones y devuelve las vistas o redirecciones. Las consultas y las operaciones del dominio se ejecutan a través de los modelos; el registro se coordina con `RegistrarPropuesta`, sin dependencias de Blade ni respuestas HTTP.

- `app/Builders/AccionSustentabilidadBuilder.php`: reúne las consultas Eloquent del catálogo, las propuestas del solicitante y la bandeja de evaluación. El catálogo utiliza un orden fijo por fecha de registro descendente.
- `app/Models/AccionSustentabilidad.php`: define atributos, relaciones y operaciones del dominio; ofrece consultas completas o paginadas utilizando su Builder.
- `app/Actions/AccionSustentabilidad/RegistrarPropuesta.php`: coordina el registro, la elección del estado inicial, el historial y las evidencias dentro de una transacción; elimina los archivos nuevos si la operación falla.

## Seguridad

No versionar `.env`, `.env.testing` ni otras credenciales. El archivo `.env.example` debe contener únicamente valores de referencia, nunca contraseñas o secretos reales.
