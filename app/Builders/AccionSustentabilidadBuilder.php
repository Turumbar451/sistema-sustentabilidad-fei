<?php

declare(strict_types=1);

namespace App\Builders;

use App\Enums\EstadoAccionEnum;
use App\Models\AccionSustentabilidad;
use App\Models\EstadoAccion;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/** @extends Builder<AccionSustentabilidad> */
class AccionSustentabilidadBuilder extends Builder
{
    public function delSolicitante(int $idUsuario): static
    {
        if ($idUsuario < 1) {
            throw new InvalidArgumentException('Los identificadores deben ser enteros positivos.');
        }

        return $this->where('idUsuarioSolicitante', $idUsuario);
    }

    public function publicadas(): static
    {
        return $this->whereHas(
            'estadoAccion',
            static fn (Builder $estado): Builder => $estado
                ->whereIn('nombre', EstadoAccionEnum::valoresVisiblesEnCatalogo()),
        );
    }

    public function paraEvaluacion(): static
    {
        return $this
            ->select([
                'idAccion',
                'folio',
                'nombre',
                'fechaRegistro',
                'idEjeTrabajo',
                'idEstadoAccion',
                'idUsuarioSolicitante',
            ])
            ->whereHas(
                'estadoAccion',
                static fn (Builder $estado): Builder => $estado->whereIn('nombre', [
                    EstadoAccionEnum::PendienteDeRevision->value,
                    EstadoAccionEnum::CorreccionesSolicitadas->value,
                ]),
            )
            ->with([
                'ejeTrabajo:idEjeTrabajo,nombre',
                'estadoAccion:idEstadoAccion,nombre',
                'solicitante:idUsuario,nombreCompleto',
            ])
            ->orderBy(
                EstadoAccion::query()
                    ->selectRaw('CASE WHEN nombre = ? THEN 0 ELSE 1 END', [EstadoAccionEnum::PendienteDeRevision->value])
                    ->whereColumn('EstadoAccion.idEstadoAccion', 'AccionSustentabilidad.idEstadoAccion'),
            )
            ->orderBy('fechaRegistro')
            ->orderBy('idAccion');
    }

    public function paraCatalogo(): static
    {
        return $this
            ->select([
                'idAccion',
                'folio',
                'nombre',
                'descripcion',
                'requerimientos',
                'modalidad',
                'formaTrabajo',
                'fechaRegistro',
                'fechaInicio',
                'fechaTermino',
                'idEjeTrabajo',
                'idUsuarioSolicitante',
                'idEstadoAccion',
            ])
            ->publicadas()
            ->with([
                'ejeTrabajo:idEjeTrabajo,nombre',
                'estadoAccion:idEstadoAccion,nombre',
            ])
            ->orderByDesc('fechaRegistro')
            ->orderByDesc('idAccion');
    }
}
