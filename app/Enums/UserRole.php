<?php

declare(strict_types=1);

namespace App\Enums;

enum UserRole: string
{
    case Developer = 'developer';
    case Admin = 'admin';
    case Bodega = 'bodega';
    case Cliente = 'cliente';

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
            self::Developer => 'Developer',
            self::Admin => 'Administrador',
            self::Bodega => 'Operador de Bodega',
            self::Cliente => 'Cliente',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Developer => 'dark',
            self::Admin => 'danger',
            self::Bodega => 'warning',
            self::Cliente => 'primary',
        };
    }

    public function canAccessAdminPanel(): bool
    {
        return match ($this) {
            self::Developer, self::Admin, self::Bodega => true,
            self::Cliente => false,
        };
    }

    public function canAccessPortalPanel(): bool
    {
        return $this === self::Cliente;
    }
}
