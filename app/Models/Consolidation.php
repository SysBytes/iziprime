<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ConsolidationStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Consolidation extends Model
{
    use HasFactory;
    use SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'user_id',
        'warehouse_id',
        'created_by',
        'status',
        'total_packages',
        'total_weight_lb',
        'volumetric_weight_lb',
        'billable_weight_lb',
        'declared_value_usd',
        'repack_requested',
        'insurance_requested',
        'content_description',
        'client_notes',
        'warehouse_notes',
        'consolidated_at',
        'dispatched_at',
        'delivered_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ConsolidationStatus::class,
            'total_packages' => 'integer',
            'total_weight_lb' => 'decimal:2',
            'volumetric_weight_lb' => 'decimal:2',
            'billable_weight_lb' => 'decimal:2',
            'declared_value_usd' => 'decimal:2',
            'repack_requested' => 'boolean',
            'insurance_requested' => 'boolean',
            'consolidated_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function packages(): HasMany
    {
        return $this->hasMany(Package::class);
    }

    public function liquidations(): HasMany
    {
        return $this->hasMany(Liquidation::class);
    }

    public function latestLiquidation(): HasOne
    {
        return $this->hasOne(Liquidation::class)->latestOfMany();
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ShipmentEvent::class)->orderByDesc('occurred_at');
    }

    /**
     * @return Collection<int, ShipmentEvent>
     */
    public function timelineEvents(): Collection
    {
        $packageIds = $this->packages()->pluck('id')->all();

        return ShipmentEvent::query()
            ->where(function (Builder $query) use ($packageIds): void {
                $query->where('consolidation_id', $this->getKey());

                if ($packageIds !== []) {
                    $query->orWhereIn('package_id', $packageIds);
                }
            })
            ->chronological()
            ->get();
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

    public function scopeStatus(Builder $query, ConsolidationStatus|string $status): Builder
    {
        $value = $status instanceof ConsolidationStatus ? $status->value : $status;

        return $query->where('status', $value);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNotIn('status', [
            ConsolidationStatus::Entregada->value,
            ConsolidationStatus::Cancelada->value,
        ]);
    }

    public function scopeByCode(Builder $query, string $code): Builder
    {
        return $query->where('code', strtoupper(trim($code)));
    }
}
