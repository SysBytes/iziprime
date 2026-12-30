<?php

declare(strict_types=1);

namespace App\Enums;

enum ScanOutcome: string
{
    case MatchedPrealert = 'matched_prealert';
    case UnassociatedCreated = 'unassociated_created';
    case DuplicateBlocked = 'duplicate_blocked';
    case SecondaryTrackingDetected = 'secondary_tracking_detected';

    public function label(): string
    {
        return match ($this) {
            self::MatchedPrealert => 'Prealerta Asociada · En Bodega',
            self::UnassociatedCreated => 'Sin Prealerta · Por Asociar',
            self::DuplicateBlocked => 'Duplicado Bloqueado',
            self::SecondaryTrackingDetected => 'Tracking Secundario / Reetiquetado',
        };
    }

    public function severity(): string
    {
        return match ($this) {
            self::MatchedPrealert => 'success',
            self::UnassociatedCreated, self::SecondaryTrackingDetected => 'warning',
            self::DuplicateBlocked => 'danger',
        };
    }
}
