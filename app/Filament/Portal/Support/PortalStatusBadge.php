<?php

declare(strict_types=1);

namespace App\Filament\Portal\Support;

use App\Enums\LogisticsStatus;
use App\Enums\ShipmentStatus;

final class PortalStatusBadge
{
    public static function logisticsColor(LogisticsStatus|string|null $status): string
    {
        $resolved = $status instanceof LogisticsStatus
            ? $status
            : ($status !== null ? LogisticsStatus::tryFrom($status) : null);

        return match ($resolved) {
            LogisticsStatus::Prealertado => 'gray',
            LogisticsStatus::EnBodega => 'blue',
            LogisticsStatus::PorAsociar => 'warning',
            LogisticsStatus::Consolidado => 'indigo',
            LogisticsStatus::Despachado, LogisticsStatus::Entregado => 'success',
            null => 'gray',
        };
    }

    public static function logisticsIcon(LogisticsStatus|string|null $status): string
    {
        $resolved = $status instanceof LogisticsStatus
            ? $status
            : ($status !== null ? LogisticsStatus::tryFrom($status) : null);

        return match ($resolved) {
            LogisticsStatus::Prealertado => 'heroicon-m-bell-alert',
            LogisticsStatus::EnBodega => 'heroicon-m-building-storefront',
            LogisticsStatus::PorAsociar => 'heroicon-m-question-mark-circle',
            LogisticsStatus::Consolidado => 'heroicon-m-squares-plus',
            LogisticsStatus::Despachado => 'heroicon-m-paper-airplane',
            LogisticsStatus::Entregado => 'heroicon-m-check-badge',
            null => 'heroicon-m-clock',
        };
    }

    public static function logisticsLabel(LogisticsStatus|string|null $status): string
    {
        $resolved = $status instanceof LogisticsStatus
            ? $status
            : ($status !== null ? LogisticsStatus::tryFrom($status) : null);

        return $resolved?->label() ?? (string) $status;
    }

    public static function logisticsShortLabel(LogisticsStatus|string|null $status): string
    {
        $resolved = $status instanceof LogisticsStatus
            ? $status
            : ($status !== null ? LogisticsStatus::tryFrom($status) : null);

        return match ($resolved) {
            LogisticsStatus::Prealertado => 'Prealertado',
            LogisticsStatus::EnBodega => 'En Bodega',
            LogisticsStatus::PorAsociar => 'Por Asociar',
            LogisticsStatus::Consolidado => 'Consolidado',
            LogisticsStatus::Despachado => 'Despachado',
            LogisticsStatus::Entregado => 'Entregado',
            null => (string) $status,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function logisticsFilterOptions(): array
    {
        $options = [];

        foreach (LogisticsStatus::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    public static function shipmentColor(ShipmentStatus|string|null $status): string
    {
        $resolved = $status instanceof ShipmentStatus
            ? $status
            : ($status !== null ? ShipmentStatus::tryFrom($status) : null);

        return match ($resolved) {
            ShipmentStatus::Pendiente => 'gray',
            ShipmentStatus::Despachado => 'indigo',
            ShipmentStatus::EnTransito => 'blue',
            ShipmentStatus::EnAduana, ShipmentStatus::Reenviado => 'warning',
            ShipmentStatus::EnReparto => 'info',
            ShipmentStatus::Entregado => 'success',
            ShipmentStatus::Devuelto => 'danger',
            null => 'gray',
        };
    }

    public static function shipmentIcon(ShipmentStatus|string|null $status): string
    {
        $resolved = $status instanceof ShipmentStatus
            ? $status
            : ($status !== null ? ShipmentStatus::tryFrom($status) : null);

        return match ($resolved) {
            ShipmentStatus::Pendiente => 'heroicon-m-shopping-cart',
            ShipmentStatus::Despachado => 'heroicon-m-cube',
            ShipmentStatus::EnTransito => 'heroicon-m-paper-airplane',
            ShipmentStatus::EnAduana => 'heroicon-m-shield-check',
            ShipmentStatus::EnReparto => 'heroicon-m-building-storefront',
            ShipmentStatus::Reenviado => 'heroicon-m-arrow-path',
            ShipmentStatus::Entregado => 'heroicon-m-check-badge',
            ShipmentStatus::Devuelto => 'heroicon-m-exclamation-triangle',
            null => 'heroicon-m-clock',
        };
    }

    public static function shipmentLabel(ShipmentStatus|string|null $status): string
    {
        $resolved = $status instanceof ShipmentStatus
            ? $status
            : ($status !== null ? ShipmentStatus::tryFrom($status) : null);

        return $resolved?->label() ?? (string) $status;
    }

    public static function shipmentShortLabel(ShipmentStatus|string|null $status): string
    {
        $resolved = $status instanceof ShipmentStatus
            ? $status
            : ($status !== null ? ShipmentStatus::tryFrom($status) : null);

        return match ($resolved) {
            ShipmentStatus::Pendiente => 'Envío iziprime',
            ShipmentStatus::Despachado => 'Consolidado',
            ShipmentStatus::EnTransito => 'Aerolínea',
            ShipmentStatus::EnAduana => 'Aduana',
            ShipmentStatus::EnReparto => 'Bodega Bogotá',
            ShipmentStatus::Reenviado => 'Reenviado',
            ShipmentStatus::Entregado => 'Entregado',
            ShipmentStatus::Devuelto => 'Devuelto',
            null => (string) $status,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function shipmentFilterOptions(): array
    {
        $options = [];

        foreach (ShipmentStatus::orderedWorkflowCases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
