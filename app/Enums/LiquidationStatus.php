<?php

declare(strict_types=1);

namespace App\Enums;

enum LiquidationStatus: string
{
    case Pendiente = 'pendiente';
    case Emitida = 'emitida';
    case Pagada = 'pagada';
    case Anulada = 'anulada';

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
            self::Emitida => 'Emitida',
            self::Pagada => 'Pagada',
            self::Anulada => 'Anulada',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Pendiente => 'warning',
            self::Emitida => 'info',
            self::Pagada => 'success',
            self::Anulada => 'danger',
        };
    }
}
