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
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Prealert extends Model
{
    use HasFactory;
    use SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'tracking_number',
        'carrier',
        'store_name',
        'declared_value_usd',
        'wish_to_consolidate',
        'item_description',
        'quantity',
        'invoice_path',
        'notes',
        'status',
        'expected_arrival_at',
        'matched_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'declared_value_usd' => 'decimal:2',
            'wish_to_consolidate' => 'boolean',
            'quantity' => 'integer',
            'status' => LogisticsStatus::class,
            'expected_arrival_at' => 'date',
            'matched_at' => 'datetime',
        ];
    }

    protected function trackingNumber(): Attribute
    {
        return Attribute::make(
            set: static fn (string $value): string => strtoupper(trim($value)),
        );
    }

    public function isEditableByClient(): bool
    {
        return $this->status === LogisticsStatus::Prealertado;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function package(): HasOne
    {
        return $this->hasOne(Package::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ShipmentEvent::class)->orderBy('occurred_at')->orderBy('id');
    }

    /**
     * @return Collection<int, ShipmentEvent>
     */
    public function timelineEvents(): Collection
    {
        $packageId = $this->package()->value('id');
        $consolidationId = $packageId !== null
            ? Package::query()->whereKey($packageId)->value('consolidation_id')
            : null;

        $shipmentIds = ($packageId !== null || $consolidationId !== null)
            ? Shipment::query()
                ->where(static function (Builder $query) use ($packageId, $consolidationId): void {
                    if ($packageId !== null) {
                        $query->where('package_id', $packageId);
                    }
                    if ($consolidationId !== null) {
                        $query->orWhere('consolidation_id', $consolidationId);
                    }
                })
                ->pluck('id')
                ->all()
            : [];

        return ShipmentEvent::query()
            ->publicOnly()
            ->where(function (Builder $query) use ($packageId, $consolidationId, $shipmentIds): void {
                $query->where('prealert_id', $this->getKey());

                if ($packageId !== null) {
                    $query->orWhere('package_id', $packageId);
                }

                if ($consolidationId !== null) {
                    $query->orWhere('consolidation_id', $consolidationId);
                }

                if ($shipmentIds !== []) {
                    $query->orWhereIn('shipment_id', $shipmentIds);
                }
            })
            ->chronological()
            ->get();
    }

    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    public function scopeStatus(Builder $query, LogisticsStatus|string $status): Builder
    {
        $value = $status instanceof LogisticsStatus ? $status->value : $status;

        return $query->where('status', $value);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', LogisticsStatus::Prealertado->value);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', '!=', LogisticsStatus::Entregado->value);
    }

    public function scopeByTracking(Builder $query, string $trackingNumber): Builder
    {
        return $query->where('tracking_number', strtoupper(trim($trackingNumber)));
    }
}
