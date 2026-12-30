<?php

declare(strict_types=1);

namespace App\Filament\Admin\Support;

use App\Enums\ConsolidationStatus;
use App\Enums\LogisticsStatus;
use App\Enums\PaymentStatus;
use App\Enums\ShipmentStatus;

final class AdminStatusBadge
{
    public static function color(LogisticsStatus|string|null $status): string
    {
        $resolved = self::resolve($status);

        return match ($resolved) {
            LogisticsStatus::Prealertado => 'gray',
            LogisticsStatus::EnBodega => 'blue',
            LogisticsStatus::PorAsociar => 'warning',
            LogisticsStatus::Consolidado => 'indigo',
            LogisticsStatus::Despachado, LogisticsStatus::Entregado => 'success',
            null => 'gray',
        };
    }

    public static function icon(LogisticsStatus|string|null $status): string
    {
        $resolved = self::resolve($status);

        return match ($resolved) {
            LogisticsStatus::Prealertado => 'heroicon-m-bell-alert',
            LogisticsStatus::EnBodega => 'heroicon-m-building-storefront',
            LogisticsStatus::PorAsociar => 'heroicon-m-exclamation-triangle',
            LogisticsStatus::Consolidado => 'heroicon-m-squares-plus',
            LogisticsStatus::Despachado => 'heroicon-m-paper-airplane',
            LogisticsStatus::Entregado => 'heroicon-m-check-badge',
            null => 'heroicon-m-clock',
        };
    }

    public static function label(LogisticsStatus|string|null $status): string
    {
        return self::resolve($status)?->label() ?? (string) $status;
    }

    public static function shortLabel(LogisticsStatus|string|null $status): string
    {
        return match (self::resolve($status)) {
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
    public static function filterOptions(): array
    {
        $options = [];

        foreach (LogisticsStatus::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    public static function consolidationColor(ConsolidationStatus|string|null $status): string
    {
        $resolved = self::resolveConsolidation($status);

        return match ($resolved) {
            ConsolidationStatus::Borrador => 'gray',
            ConsolidationStatus::Solicitada => 'blue',
            ConsolidationStatus::EnProceso => 'warning',
            ConsolidationStatus::Consolidada, ConsolidationStatus::Liquidada => 'indigo',
            ConsolidationStatus::Despachada, ConsolidationStatus::Entregada => 'success',
            ConsolidationStatus::Cancelada => 'danger',
            null => 'gray',
        };
    }

    public static function consolidationIcon(ConsolidationStatus|string|null $status): string
    {
        $resolved = self::resolveConsolidation($status);

        return match ($resolved) {
            ConsolidationStatus::Borrador => 'heroicon-m-document-text',
            ConsolidationStatus::Solicitada => 'heroicon-m-inbox',
            ConsolidationStatus::EnProceso => 'heroicon-m-wrench-screwdriver',
            ConsolidationStatus::Consolidada, ConsolidationStatus::Liquidada => 'heroicon-m-squares-plus',
            ConsolidationStatus::Despachada => 'heroicon-m-paper-airplane',
            ConsolidationStatus::Entregada => 'heroicon-m-check-badge',
            ConsolidationStatus::Cancelada => 'heroicon-m-x-circle',
            null => 'heroicon-m-clock',
        };
    }

    public static function consolidationLabel(ConsolidationStatus|string|null $status): string
    {
        return self::resolveConsolidation($status)?->label() ?? (string) $status;
    }

    /**
     * @return array<string, string>
     */
    public static function consolidationFilterOptions(): array
    {
        $options = [];

        foreach (ConsolidationStatus::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    public static function paymentColor(PaymentStatus|string|null $status): string
    {
        $resolved = self::resolvePayment($status);

        return match ($resolved) {
            PaymentStatus::Pendiente => 'warning',
            PaymentStatus::Pagado => 'success',
            PaymentStatus::Exonerado => 'gray',
            null => 'gray',
        };
    }

    public static function paymentIcon(PaymentStatus|string|null $status): string
    {
        $resolved = self::resolvePayment($status);

        return match ($resolved) {
            PaymentStatus::Pendiente => 'heroicon-m-clock',
            PaymentStatus::Pagado => 'heroicon-m-check-circle',
            PaymentStatus::Exonerado => 'heroicon-m-shield-check',
            null => 'heroicon-m-clock',
        };
    }

    public static function paymentLabel(PaymentStatus|string|null $status): string
    {
        return self::resolvePayment($status)?->label() ?? (string) $status;
    }

    public static function paymentShortLabel(PaymentStatus|string|null $status): string
    {
        return match (self::resolvePayment($status)) {
            PaymentStatus::Pendiente => 'Pendiente',
            PaymentStatus::Pagado => 'Pagado',
            PaymentStatus::Exonerado => 'Exonerado',
            null => (string) $status,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function paymentFilterOptions(): array
    {
        return PaymentStatus::options();
    }

    public static function shipmentColor(ShipmentStatus|string|null $status): string
    {
        return match (self::resolveShipment($status)) {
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
        return match (self::resolveShipment($status)) {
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
        return self::resolveShipment($status)?->label() ?? (string) $status;
    }

    public static function shipmentShortLabel(ShipmentStatus|string|null $status): string
    {
        return match (self::resolveShipment($status)) {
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

    private static function resolve(LogisticsStatus|string|null $status): ?LogisticsStatus
    {
        if ($status instanceof LogisticsStatus) {
            return $status;
        }

        return $status !== null ? LogisticsStatus::tryFrom($status) : null;
    }

    private static function resolveConsolidation(ConsolidationStatus|string|null $status): ?ConsolidationStatus
    {
        if ($status instanceof ConsolidationStatus) {
            return $status;
        }

        return $status !== null ? ConsolidationStatus::tryFrom($status) : null;
    }

    private static function resolvePayment(PaymentStatus|string|null $status): ?PaymentStatus
    {
        if ($status instanceof PaymentStatus) {
            return $status;
        }

        return $status !== null ? PaymentStatus::tryFrom($status) : null;
    }

    private static function resolveShipment(ShipmentStatus|string|null $status): ?ShipmentStatus
    {
        if ($status instanceof ShipmentStatus) {
            return $status;
        }

        return $status !== null ? ShipmentStatus::tryFrom($status) : null;
    }
}
