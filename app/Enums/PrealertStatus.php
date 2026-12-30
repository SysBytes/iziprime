<?php

declare(strict_types=1);

namespace App\Enums;

enum PrealertStatus: string
{
    case Pendiente = 'pendiente';
    case Recibida = 'recibida';
    case Asociada = 'asociada';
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
            self::Pendiente => 'Pendiente',
            self::Recibida => 'Recibida en Bodega',
            self::Asociada => 'Asociada a Paquete',
            self::Cancelada => 'Cancelada',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Pendiente => 'warning',
            self::Recibida => 'info',
            self::Asociada => 'success',
            self::Cancelada => 'danger',
        };
    }
}
