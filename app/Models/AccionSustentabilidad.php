<?php

declare(strict_types=1);

namespace App\Models;

use App\Builders\AccionSustentabilidadBuilder;
use App\Enums\EstadoAccionEnum;
use App\Enums\FormaTrabajoEnum;
use App\Enums\RolSistemaEnum;
use App\Support\AccionSustentabilidad\TransicionEstadoAccion;
use Database\Factories\AccionSustentabilidadFactory;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\HasBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class AccionSustentabilidad extends Model
{
    /* comentarion PHPDoc que utilizan los editores para autocompletado y sugerencias */
    /** @use HasBuilder<AccionSustentabilidadBuilder> */
    use HasBuilder;

    /** @use HasFactory<AccionSustentabilidadFactory> */
    use HasFactory;

    // propiedades definidas por eloquent, no son palabras reservadas.
    protected static string $builder = AccionSustentabilidadBuilder::class;

    protected $table = 'AccionSustentabilidad';

    protected $primaryKey = 'idAccion';

    // si dejamos en true, entonces Eloquent espera que existan las columnas created_at y updated_at
    public $timestamps = false;

    // columnas que se pueden asignar masivamente (create, fill, update)
    protected $fillable = [
        'folio',
        'nombre',
        'descripcion',
        'modalidad',
        'formaTrabajo',
        'fechaRegistro',
        'fechaInicio',
        'fechaTermino',
        'requerimientos',
        'numeroParticipantes',
        'idEjeTrabajo',
        'idUsuarioSolicitante',
        'idEstadoAccion',
    ];

    protected function casts(): array
    {
        return [
            'formaTrabajo' => FormaTrabajoEnum::class,
            'fechaRegistro' => 'immutable_datetime',
            'fechaInicio' => 'immutable_date',
            'fechaTermino' => 'immutable_date',
            'numeroParticipantes' => 'integer',
        ];
    }

    // accessors es una forma de definir propiedades calculdas que no existen en la base de datos
    // fn() define la funcion getter con la logica del calculo
    // attribute crea el objeto que guarda la funcion
    // fechaInicioFormateada asocia la propiedad calculada con el nombre de la funcion
    protected function fechaInicioFormateada(): Attribute
    {
        // que hacer cunando alguien pida este dato
        return Attribute::get(fn (): ?string => $this->fechaInicio?->format('d/m/Y'));
    }

    protected function fechaTerminoFormateada(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->fechaTermino?->format('d/m/Y'));
    }

    protected function fechaRegistroFormateada(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->fechaRegistro?->format('d/m/Y'));
    }

    // belongsTo indica que este modelo (AccionSustentabilidad)
    // tiene una llave foranea(muchos) que apunta a un registro en EjeTrabajo.
    public function ejeTrabajo(): BelongsTo
    {
        // 1. Modelo relacionado
        // 2. Columna foranea en la tabla actual (AccionSustentabilidad)
        // 3. Columna referenciada en la tabla relacionada (EjeTrabajo)
        return $this->belongsTo(EjeTrabajo::class, 'idEjeTrabajo', 'idEjeTrabajo');
    }

    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(
            UsuarioInstitucional::class,
            'idUsuarioSolicitante',
            'idUsuario',
        );
    }

    public function estadoAccion(): BelongsTo
    {
        return $this->belongsTo(
            EstadoAccion::class,
            'idEstadoAccion',
            'idEstadoAccion',
        );
    }

    // hasMany indica que este modelo apunta a muchos registros
    public function historialEstados(): HasMany
    {
        return $this->hasMany(HistorialEstadoAccion::class, 'idAccion', 'idAccion')
        // ordena por fecha, y si no, por historial.
            ->orderBy('fechaCambio')
            ->orderBy('idHistorial');
    }

    public function participaciones(): HasMany
    {
        return $this->hasMany(Participacion::class, 'idAccion', 'idAccion');
    }

    public function evidencias(): HasMany
    {
        return $this->hasMany(Evidencia::class, 'idAccion', 'idAccion');
    }

    /** @return LengthAwarePaginator<int, self> */
    public static function paginarAccionesPublicadas(
        int $porPagina = 9,
        int $pagina = 1,
    ): LengthAwarePaginator {
        return static::query()->paraCatalogo()->paginate($porPagina, ['*'], 'page', $pagina);
    }

    /** @return LengthAwarePaginator<int, self> */
    public static function paginarPropuestasDelSolicitante(
        int $idUsuario,
        int $porPagina = 10,
        int $pagina = 1,
    ): LengthAwarePaginator {
        return static::query()
            ->delSolicitante($idUsuario)
            ->select([
                'idAccion',
                'folio',
                'nombre',
                'fechaRegistro',
                'idEjeTrabajo',
                'idEstadoAccion',
                'idUsuarioSolicitante',
            ])
            ->with([
                'ejeTrabajo:idEjeTrabajo,nombre',
                'estadoAccion:idEstadoAccion,nombre',
            ])
            ->orderByDesc('fechaRegistro')
            ->orderByDesc('idAccion')
            ->paginate($porPagina, ['*'], 'page', $pagina);
    }

    /** @return LengthAwarePaginator<int, self> */
    public static function paginarPropuestasParaEvaluacion(
        int $porPagina = 10,
        int $pagina = 1,
    ): LengthAwarePaginator {
        return static::query()->paraEvaluacion()->paginate($porPagina, ['*'], 'page', $pagina);
    }

    public function esVisibleEnCatalogo(): bool
    {
        $this->loadMissing('estadoAccion:idEstadoAccion,nombre');

        return $this->estadoAccion->nombre->esVisibleEnCatalogo();
    }

    public function cargarRelacionesConsulta(): self
    {
        $this->loadMissing([
            'ejeTrabajo:idEjeTrabajo,nombre',
            'estadoAccion:idEstadoAccion,nombre',
            'solicitante:idUsuario,nombreCompleto',
            'evidencias',
        ])->loadCount('participaciones');

        return $this;
    }

    public function cargarRelacionesDetallePropia(): self
    {
        $this->loadMissing([
            'ejeTrabajo:idEjeTrabajo,nombre',
            'estadoAccion:idEstadoAccion,nombre',
            'solicitante:idUsuario,nombreCompleto',
            'evidencias',
            'historialEstados.estadoAccion:idEstadoAccion,nombre',
            'historialEstados.usuarioResponsable:idUsuario,nombreCompleto',
        ])->loadCount('participaciones');

        return $this;
    }

    public function cargarRelacionesEvaluacion(): self
    {
        $this->load([
            'ejeTrabajo:idEjeTrabajo,nombre',
            'estadoAccion:idEstadoAccion,nombre',
            'solicitante',
            'evidencias',
            'historialEstados.estadoAccion:idEstadoAccion,nombre',
            'historialEstados.usuarioResponsable:idUsuario,nombreCompleto',
        ])->loadCount('participaciones');

        return $this;
    }

    public function puedeSerEditadaPor(?UsuarioInstitucional $solicitante): bool
    {
        if ($solicitante === null
            || $this->idUsuarioSolicitante !== $solicitante->getKey()
            || ! $solicitante->tieneAlgunRol([RolSistemaEnum::Estudiante, RolSistemaEnum::Maestro])) {
            return false;
        }

        $this->loadMissing('estadoAccion:idEstadoAccion,nombre');

        return $this->estadoAccion?->nombre?->esEditable() ?? false;
    }

    public function autorizarEdicion(?UsuarioInstitucional $solicitante): void
    {
        if (! $this->puedeSerEditadaPor($solicitante)) {
            throw new AuthorizationException('No puedes editar esta propuesta en su estado actual.');
        }
    }

    public function ultimaEvaluacion(): ?HistorialEstadoAccion
    {
        $this->loadMissing('historialEstados.estadoAccion:idEstadoAccion,nombre');

        return $this->historialEstados->last(
            static fn (HistorialEstadoAccion $historial): bool => in_array($historial->estadoAccion?->nombre, [
                EstadoAccionEnum::CorreccionesSolicitadas,
                EstadoAccionEnum::Aprobada,
                EstadoAccionEnum::Rechazada,
            ], true),
        );
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  list<UploadedFile>  $evidencias
     */
    public function actualizarPropuesta(array $datos, array $evidencias, UsuarioInstitucional $solicitante): void
    {
        $archivosGuardados = [];

        try {
            DB::transaction(function () use ($datos, $evidencias, $solicitante, &$archivosGuardados): void {
                $accion = static::query()->lockForUpdate()->findOrFail($this->getKey());
                $accion->autorizarEdicion($solicitante);

                $accion->update(Arr::only($datos, [
                    'nombre',
                    'descripcion',
                    'idEjeTrabajo',
                    'modalidad',
                    'formaTrabajo',
                    'fechaInicio',
                    'fechaTermino',
                    'requerimientos',
                ]));

                if ($accion->estadoAccion->nombre === EstadoAccionEnum::CorreccionesSolicitadas) {
                    $rol = $solicitante->tieneRol(RolSistemaEnum::Estudiante)
                        ? RolSistemaEnum::Estudiante
                        : RolSistemaEnum::Maestro;

                    TransicionEstadoAccion::validar(
                        $accion->estadoAccion->nombre,
                        EstadoAccionEnum::PendienteDeRevision,
                        $rol,
                    );

                    $estadoPendiente = EstadoAccion::query()
                        ->where('nombre', EstadoAccionEnum::PendienteDeRevision->value)
                        ->firstOrFail();

                    $accion->registrarCambioEstado(
                        $estadoPendiente->getKey(),
                        $solicitante->getKey(),
                        'El solicitante corrigió la propuesta y la reenvió a revisión.',
                    );
                }

                foreach ($evidencias as $archivo) {
                    $ruta = $archivo->store('evidencias/'.$accion->getKey(), 'public');

                    if ($ruta === false) {
                        throw new RuntimeException('No se pudo guardar la evidencia.');
                    }

                    $archivosGuardados[] = $ruta;

                    $accion->evidencias()->create([
                        'nombreArchivo' => $archivo->getClientOriginalName(),
                        'ubicacionArchivo' => $ruta,
                        'tipoArchivo' => $archivo->getMimeType(),
                        'fechaCarga' => now(),
                        'idUsuarioCarga' => $solicitante->getKey(),
                    ]);
                }
            });
        } catch (Throwable $exception) {
            if ($archivosGuardados !== []) {
                Storage::disk('public')->delete($archivosGuardados);
            }

            throw $exception;
        }

        $this->refresh();
    }

    public function cancelarPropuesta(UsuarioInstitucional $solicitante): void
    {
        DB::transaction(function () use ($solicitante): void {
            $accion = static::query()->lockForUpdate()->findOrFail($this->getKey());

            if (! $accion->puedeSerEditadaPor($solicitante)) {
                throw new AuthorizationException('No puedes cancelar esta propuesta en su estado actual.');
            }

            $rol = $solicitante->tieneRol(RolSistemaEnum::Estudiante)
                ? RolSistemaEnum::Estudiante
                : RolSistemaEnum::Maestro;

            TransicionEstadoAccion::validar(
                $accion->estadoAccion->nombre,
                EstadoAccionEnum::Cancelada,
                $rol,
            );

            $accion->registrarCambioEstado(
                EstadoAccion::idPara(EstadoAccionEnum::Cancelada),
                $solicitante->getKey(),
                'Propuesta cancelada por el solicitante.',
            );
        });

        $this->refresh();
    }

    public function dictaminar(
        EstadoAccionEnum $destino,
        UsuarioInstitucional $responsable,
        string $motivo,
    ): void {
        if (! $responsable->tieneRol(RolSistemaEnum::CoordinadoraSustentabilidad)) {
            throw new DomainException('Solo la coordinadora de sustentabilidad puede dictaminar propuestas.');
        }

        DB::transaction(function () use ($destino, $responsable, $motivo): void {
            $accion = static::query()->lockForUpdate()->findOrFail($this->getKey());

            // El cierre con evidencias pertenece a CU-06, no al dictamen de CU-03.
            if (! $accion->estadoAccion->nombre->esEvaluable()) {
                throw new DomainException('La transición de estado no está permitida.');
            }

            TransicionEstadoAccion::validar(
                $accion->estadoAccion->nombre,
                $destino,
                RolSistemaEnum::CoordinadoraSustentabilidad,
                $motivo,
            );

            $nuevoEstado = EstadoAccion::query()->where('nombre', $destino->value)->firstOrFail();

            if (! $accion->historialEstados()->exists()) {
                $accion->historialEstados()->create([
                    'idEstadoAccion' => $accion->idEstadoAccion,
                    'idUsuarioResponsable' => null,
                    'fechaCambio' => now(),
                    'motivo' => 'Estado previo al primer dictamen.',
                ]);
            }

            $accion->registrarCambioEstado($nuevoEstado->getKey(), $responsable->getKey(), trim($motivo));
        });

        $this->refresh();
    }

    public function registrarCambioEstado(
        int $idNuevoEstado,
        ?int $idUsuarioResponsable,
        ?string $motivo = null,
    ): void {
        DB::transaction(function () use ($idNuevoEstado, $idUsuarioResponsable, $motivo): void {
            $accion = static::query()->lockForUpdate()->findOrFail($this->getKey());
            EstadoAccion::query()->findOrFail($idNuevoEstado);

            $accion->historialEstados()->create([
                'idEstadoAccion' => $idNuevoEstado,
                'idUsuarioResponsable' => $idUsuarioResponsable,
                'fechaCambio' => now(),
                'motivo' => $motivo,
            ]);

            $accion->update(['idEstadoAccion' => $idNuevoEstado]);
        });

        $this->idEstadoAccion = $idNuevoEstado;
        $this->syncOriginalAttribute('idEstadoAccion');
        $this->unsetRelation('estadoAccion');
        $this->unsetRelation('historialEstados');
    }
}
