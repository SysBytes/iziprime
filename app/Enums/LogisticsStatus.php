<?php

declare(strict_types=1);

namespace App\Enums;

enum LogisticsStatus: string
{
    case Prealertado = 'prealertado';
    case EnBodega = 'en_bodega';
    case PorAsociar = 'por_asociar';
    case Consolidado = 'consolidado';
    case Despachado = 'despachado';
    case Entregado = 'entregado';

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
            self::Prealertado => 'Prealertado',
            self::EnBodega => 'En Bodega USA',
            self::PorAsociar => 'Por Asociar',
            self::Consolidado => 'Consolidado',
            self::Despachado => 'Despachado a Colombia',
            self::Entregado => 'Entregado',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Prealertado => 'secondary',
            self::EnBodega => 'info',
            self::PorAsociar => 'warning',
            self::Consolidado => 'primary',
            self::Despachado => 'primary',
            self::Entregado => 'success',
        };
    }
}
