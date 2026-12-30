<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LogisticsStatus;
use App\Enums\ShipmentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShipmentEvent extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'shipment_id',
        'package_id',
        'prealert_id',
        'consolidation_id',
        'recorded_by',
        'status',
        'tracking_number',
        'secondary_tracking_number',
        'carrier',
        'is_reshipment',
        'location',
        'description',
        'metadata',
        'is_public',
        'occurred_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => LogisticsStatus::class,
            'is_reshipment' => 'boolean',
            'metadata' => 'array',
            'is_public' => 'boolean',
            'occurred_at' => 'datetime',
        ];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function prealert(): BelongsTo
    {
        return $this->belongsTo(Prealert::class);
    }

    public function consolidation(): BelongsTo
    {
        return $this->belongsTo(Consolidation::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function milestoneShipmentStatus(): ?ShipmentStatus
    {
        $meta = $this->metadata;
        if (! is_array($meta) || ! isset($meta['shipment_status']) || ! is_string($meta['shipment_status'])) {
            return null;
        }

        return ShipmentStatus::tryFrom($meta['shipment_status']);
    }

    public function scopePublicOnly(Builder $query): Builder
    {
        return $query->where('is_public', true);
    }

    public function scopeStatus(Builder $query, LogisticsStatus|string $status): Builder
    {
        $value = $status instanceof LogisticsStatus ? $status->value : $status;

        return $query->where('status', $value);
    }

    public function scopeReshipments(Builder $query): Builder
    {
        return $query->where('is_reshipment', true);
    }

    public function scopeByTracking(Builder $query, string $tracking): Builder
    {
        $normalized = strtoupper(trim($tracking));

        return $query->where(function (Builder $subQuery) use ($normalized): void {
            $subQuery->where('tracking_number', $normalized)
                ->orWhere('secondary_tracking_number', $normalized);
        });
    }

    public function scopeChronological(Builder $query): Builder
    {
        return $query->orderBy('occurred_at')->orderBy('id');
    }

    public function scopeLatestFirst(Builder $query): Builder
    {
        return $query->orderByDesc('occurred_at')->orderByDesc('id');
    }
}
