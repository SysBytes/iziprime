<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LogisticsStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Package extends Model
{
    use HasFactory;
    use SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'warehouse_code',
        'warehouse_id',
        'user_id',
        'prealert_id',
        'consolidation_id',
        'received_by',
        'parent_package_id',
        'tracking_number',
        'secondary_tracking_number',
        'carrier',
        'locker_code_received',
        'description',
        'declared_value_usd',
        'weight_lb',
        'length_in',
        'width_in',
        'height_in',
        'volumetric_weight_lb',
        'status',
        'is_reshipment',
        'received_at',
        'associated_at',
        'dispatched_at',
        'delivered_at',
        'warehouse_notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'declared_value_usd' => 'decimal:2',
            'weight_lb' => 'decimal:2',
            'length_in' => 'decimal:2',
            'width_in' => 'decimal:2',
            'height_in' => 'decimal:2',
            'volumetric_weight_lb' => 'decimal:2',
            'status' => LogisticsStatus::class,
            'is_reshipment' => 'boolean',
            'received_at' => 'datetime',
            'associated_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    protected function trackingNumber(): Attribute
    {
        return Attribute::make(
            set: static fn (string $value): string => strtoupper(trim($value)),
        );
    }

    protected function secondaryTrackingNumber(): Attribute
    {
        return Attribute::make(
            set: static fn (?string $value): ?string => $value !== null && trim($value) !== ''
                ? strtoupper(trim($value))
                : null,
        );
    }

    protected function lockerCodeReceived(): Attribute
    {
        return Attribute::make(
            set: static fn (?string $value): ?string => $value !== null && trim($value) !== ''
                ? strtoupper(trim($value))
                : null,
        );
    }

    public function billableWeightLb(): float
    {
        return max((float) ($this->weight_lb ?? 0), (float) ($this->volumetric_weight_lb ?? 0));
    }

    public function isUnassociated(): bool
    {
        return $this->status === LogisticsStatus::PorAsociar;
    }

    /**
     * @return Collection<int, ShipmentEvent>
     */
    public function timelineEvents(): Collection
    {
        $directShipmentIds = Shipment::query()
            ->where('package_id', $this->getKey())
            ->pluck('id')
            ->all();

        $sharedShipmentIds = ($directShipmentIds === [] && $this->consolidation_id !== null)
            ? Shipment::query()
                ->where('consolidation_id', $this->consolidation_id)
                ->whereNull('package_id')
                ->pluck('id')
                ->all()
            : [];

        $shipmentIds = array_values(array_unique(array_merge($directShipmentIds, $sharedShipmentIds)));

        return ShipmentEvent::query()
            ->where(function (Builder $query) use ($shipmentIds): void {
                $query->where('package_id', $this->getKey());

                if ($this->prealert_id !== null) {
                    $query->orWhere('prealert_id', $this->prealert_id);
                }

                if ($this->consolidation_id !== null) {
                    $query->orWhere(function (Builder $conQuery): void {
                        $conQuery->where('consolidation_id', $this->consolidation_id)
                            ->whereNull('shipment_id')
                            ->whereNull('package_id');
                    });
                }

                if ($shipmentIds !== []) {
                    $query->orWhereIn('shipment_id', $shipmentIds);
                }
            })
            ->chronological()
            ->get();
    }

    /**
     * Obtiene únicamente los eventos públicos para visualización del cliente en /portal.
     *
     * @return Collection<int, ShipmentEvent>
     */
    public function publicTimelineEvents(): Collection
    {
        return $this->timelineEvents()
            ->filter(static fn (ShipmentEvent $event): bool => (bool) $event->is_public)
            ->values();
    }

    public function activeShipment(): ?Shipment
    {
        $direct = Shipment::query()
            ->where('package_id', $this->getKey())
            ->latest('id')
            ->first();

        if ($direct !== null || $this->consolidation_id === null) {
            return $direct;
        }

        return Shipment::query()
            ->where('consolidation_id', $this->consolidation_id)
            ->whereNull('package_id')
            ->latest('id')
            ->first();
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function prealert(): BelongsTo
    {
        return $this->belongsTo(Prealert::class);
    }

    public function consolidation(): BelongsTo
    {
        return $this->belongsTo(Consolidation::class);
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function parentPackage(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_package_id');
    }

    public function childPackages(): HasMany
    {
        return $this->hasMany(self::class, 'parent_package_id');
    }

    public function liquidations(): HasMany
    {
        return $this->hasMany(Liquidation::class);
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ShipmentEvent::class)->orderByDesc('occurred_at');
    }

    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    public function scopeForWarehouse(Builder $query, ?int $warehouseId): Builder
    {
        if ($warehouseId === null) {
            return $query;
        }

        return $query->where('warehouse_id', $warehouseId);
    }

    public function scopeStatus(Builder $query, LogisticsStatus|string $status): Builder
    {
        $value = $status instanceof LogisticsStatus ? $status->value : $status;

        return $query->where('status', $value);
    }

    public function scopeUnassociated(Builder $query): Builder
    {
        return $query->where(function (Builder $subQuery): void {
            $subQuery->whereNull('user_id')
                ->orWhere('status', LogisticsStatus::PorAsociar->value);
        });
    }

    public function scopeInWarehouse(Builder $query): Builder
    {
        return $query->where('status', LogisticsStatus::EnBodega->value);
    }

    public function scopeAvailableForConsolidation(Builder $query): Builder
    {
        return $query->whereNotNull('user_id')
            ->whereNull('consolidation_id')
            ->where('status', LogisticsStatus::EnBodega->value);
    }

    public function scopeByTracking(Builder $query, string $tracking): Builder
    {
        $normalized = strtoupper(trim($tracking));

        return $query->where(function (Builder $subQuery) use ($normalized): void {
            $subQuery->where('tracking_number', $normalized)
                ->orWhere('secondary_tracking_number', $normalized);
        });
    }

    public function scopeReshipments(Builder $query): Builder
    {
        return $query->where('is_reshipment', true);
    }
}
