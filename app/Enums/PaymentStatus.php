<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentStatus: string
{
    case Pendiente = 'pendiente';
    case Pagado = 'pagado';
    case Exonerado = 'exonerado';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    public function label(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente de Pago',
            self::Pagado => 'Pagado',
            self::Exonerado => 'Exonerado',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Pendiente => 'warning',
            self::Pagado => 'success',
            self::Exonerado => 'secondary',
        };
    }
}
