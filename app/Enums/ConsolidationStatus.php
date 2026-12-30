<?php

declare(strict_types=1);

namespace App\Enums;

enum ConsolidationStatus: string
{
    case Borrador = 'borrador';
    case Solicitada = 'solicitada';
    case EnProceso = 'en_proceso';
    case Consolidada = 'consolidada';
    case Liquidada = 'liquidada';
    case Despachada = 'despachada';
    case Entregada = 'entregada';
    case Cancelada = 'cancelada';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::Borrador => 'Borrador',
            self::Solicitada => 'Solicitada',
            self::EnProceso => 'En Proceso',
            self::Consolidada => 'Consolidada',
            self::Liquidada => 'Liquidada',
            self::Despachada => 'Despachada',
            self::Entregada => 'Entregada',
            self::Cancelada => 'Cancelada',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Borrador => 'secondary',
            self::Solicitada => 'info',
            self::EnProceso => 'warning',
            self::Consolidada => 'primary',
            self::Liquidada => 'primary',
            self::Despachada => 'info',
            self::Entregada => 'success',
            self::Cancelada => 'danger',
        };
    }
}
