<?php

declare(strict_types=1);

namespace App\Enums;

enum EstadoAccionEnum: string
{
    case PendienteDeRevision = 'Pendiente de revision';
    case CorreccionesSolicitadas = 'Correcciones solicitadas';
    case Aprobada = 'Aprobada';
    case Rechazada = 'Rechazada';
    case Cancelada = 'Cancelada';
    case EnEjecucion = 'En ejecucion';
    /** Equivale al estado «Realizada» del documento de tesis. */
    case Finalizada = 'Finalizada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::PendienteDeRevision => 'Pendiente de revisión',
            self::CorreccionesSolicitadas => 'Correcciones solicitadas',
            self::Aprobada => 'Aprobada',
            self::Rechazada => 'Rechazada',
            self::Cancelada => 'Cancelada',
            self::EnEjecucion => 'En ejecución',
            self::Finalizada => 'Finalizada',
        };
    }

    public function esVisibleEnCatalogo(): bool
    {
        return $this === self::Aprobada
            || $this === self::EnEjecucion
            || $this === self::Finalizada;
    }

    public function esEvaluable(): bool
    {
        return $this === self::PendienteDeRevision;
    }

    public function esEditable(): bool
    {
        return $this === self::PendienteDeRevision
            || $this === self::CorreccionesSolicitadas;
    }

    /** @return list<string> */
    public static function valoresVisiblesEnCatalogo(): array
    {
        return array_values(array_map(
            static fn (self $estado): string => $estado->value,
            array_filter(self::cases(), static fn (self $estado): bool => $estado->esVisibleEnCatalogo()),
        ));
    }
}
