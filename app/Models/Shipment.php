<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ShipmentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Shipment extends Model
{
    use HasFactory;
    use SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'user_id',
        'consolidation_id',
        'package_id',
        'liquidation_id',
        'parent_shipment_id',
        'created_by',
        'carrier',
        'tracking_number',
        'secondary_carrier',
        'secondary_tracking_number',
        'is_reshipment',
        'reshipment_reason',
        'recipient_name',
        'recipient_phone',
        'destination_address_co',
        'destination_city_co',
        'status',
        'dispatched_at',
        'estimated_delivery_at',
        'delivered_at',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ShipmentStatus::class,
            'is_reshipment' => 'boolean',
            'dispatched_at' => 'datetime',
            'estimated_delivery_at' => 'date',
            'delivered_at' => 'datetime',
        ];
    }

    protected function trackingNumber(): Attribute
    {
        return Attribute::make(
            set: static fn (?string $value): ?string => $value !== null && trim($value) !== ''
                ? strtoupper(trim($value))
                : null,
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function consolidation(): BelongsTo
    {
        return $this->belongsTo(Consolidation::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function liquidation(): BelongsTo
    {
        return $this->belongsTo(Liquidation::class);
    }

    public function parentShipment(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_shipment_id');
    }

    public function reshipments(): HasMany
    {
        return $this->hasMany(self::class, 'parent_shipment_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ShipmentEvent::class)->orderByDesc('occurred_at');
    }

    public function publicEvents(): HasMany
    {
        return $this->events()->where('is_public', true);
    }

    public function chronologicalPublicEvents(): HasMany
    {
        return $this->hasMany(ShipmentEvent::class)
            ->where('is_public', true)
            ->orderBy('occurred_at')
            ->orderBy('id');
    }

    /**
     * Obtiene el historial cronológico completo de eventos públicos asociados al envío,
     * su consolidación o paquetes incluidos.
     *
     * @return Collection<int, ShipmentEvent>
     */
    public function timelineEvents(): Collection
    {
        if ($this->package_id !== null) {
            $prealertId = Package::query()->whereKey($this->package_id)->value('prealert_id');

            return ShipmentEvent::query()
                ->publicOnly()
                ->where(function (Builder $query) use ($prealertId): void {
                    $query->where('shipment_id', $this->getKey())
                        ->orWhere('package_id', $this->package_id);

                    if ($prealertId !== null) {
                        $query->orWhere('prealert_id', $prealertId);
                    }

                    if ($this->consolidation_id !== null) {
                        $query->orWhere(function (Builder $conQuery): void {
                            $conQuery->where('consolidation_id', $this->consolidation_id)
                                ->whereNull('shipment_id')
                                ->whereNull('package_id');
                        });
                    }
                })
                ->chronological()
                ->get();
        }

        $uniquePackageIds = $this->consolidation_id !== null
            ? Package::query()
                ->where('consolidation_id', $this->consolidation_id)
                ->pluck('id')
                ->unique()
                ->values()
                ->all()
            : [];

        $prealertIds = $uniquePackageIds !== []
            ? Package::query()
                ->whereIn('id', $uniquePackageIds)
                ->whereNotNull('prealert_id')
                ->pluck('prealert_id')
                ->unique()
                ->values()
                ->all()
            : [];

        return ShipmentEvent::query()
            ->publicOnly()
            ->where(function (Builder $query) use ($uniquePackageIds, $prealertIds): void {
                $query->where('shipment_id', $this->getKey());

                if ($this->consolidation_id !== null) {
                    $query->orWhere('consolidation_id', $this->consolidation_id);
                }

                if ($uniquePackageIds !== []) {
                    $query->orWhereIn('package_id', $uniquePackageIds);
                }

                if ($prealertIds !== []) {
                    $query->orWhereIn('prealert_id', $prealertIds);
                }
            })
            ->chronological()
            ->get();
    }

    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    public function scopeStatus(Builder $query, ShipmentStatus|string $status): Builder
    {
        $value = $status instanceof ShipmentStatus ? $status->value : $status;

        return $query->where('status', $value);
    }

    public function scopeReshipments(Builder $query): Builder
    {
        return $query->where('is_reshipment', true);
    }

    public function scopeByAnyTracking(Builder $query, string $tracking): Builder
    {
        $normalized = strtoupper(trim($tracking));

        return $query->where(function (Builder $subQuery) use ($normalized): void {
            $subQuery->where('tracking_number', $normalized)
                ->orWhere('secondary_tracking_number', $normalized);
        });
    }

    public function scopeInTransit(Builder $query): Builder
    {
        return $query->whereIn('status', [
            ShipmentStatus::Despachado->value,
            ShipmentStatus::EnTransito->value,
            ShipmentStatus::EnAduana->value,
            ShipmentStatus::EnReparto->value,
            ShipmentStatus::Reenviado->value,
        ]);
    }

    public function scopeDelivered(Builder $query): Builder
    {
        return $query->where('status', ShipmentStatus::Entregado->value);
    }

    public function scopeForWarehouse(Builder $query, ?int $warehouseId): Builder
    {
        if ($warehouseId === null) {
            return $query;
        }

        return $query->where(static function (Builder $subQuery) use ($warehouseId): void {
            $subQuery
                ->whereHas(
                    'consolidation',
                    static fn (Builder $q): Builder => $q->where('warehouse_id', $warehouseId),
                )
                ->orWhereHas(
                    'package',
                    static fn (Builder $q): Builder => $q->where('warehouse_id', $warehouseId),
                );
        });
    }
}
