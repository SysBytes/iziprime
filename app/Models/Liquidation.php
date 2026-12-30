<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LiquidationStatus;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Liquidation extends Model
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
        'liquidated_by',
        'status',
        'payment_status',
        'boxes_count',
        'billable_weight_lb',
        'rate_per_lb_usd',
        'freight_usd',
        'insurance_usd',
        'repack_usd',
        'reshipping_usd',
        'customs_tax_usd',
        'handling_fee_usd',
        'discount_usd',
        'total_usd',
        'exchange_rate_cop',
        'total_cop',
        'payment_reference',
        'payment_method',
        'content_description',
        'paid_at',
        'frozen_at',
        'notes',
        'calculation_snapshot',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => LiquidationStatus::class,
            'payment_status' => PaymentStatus::class,
            'boxes_count' => 'integer',
            'billable_weight_lb' => 'decimal:2',
            'rate_per_lb_usd' => 'decimal:2',
            'freight_usd' => 'decimal:2',
            'insurance_usd' => 'decimal:2',
            'repack_usd' => 'decimal:2',
            'reshipping_usd' => 'decimal:2',
            'customs_tax_usd' => 'decimal:2',
            'handling_fee_usd' => 'decimal:2',
            'discount_usd' => 'decimal:2',
            'total_usd' => 'decimal:2',
            'exchange_rate_cop' => 'decimal:2',
            'total_cop' => 'decimal:2',
            'paid_at' => 'datetime',
            'frozen_at' => 'datetime',
            'calculation_snapshot' => 'array',
        ];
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

    public function liquidatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'liquidated_by');
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    public function scopeStatus(Builder $query, LiquidationStatus|string $status): Builder
    {
        $value = $status instanceof LiquidationStatus ? $status->value : $status;

        return $query->where('status', $value);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->whereIn('status', [
            LiquidationStatus::Pendiente->value,
            LiquidationStatus::Emitida->value,
        ]);
    }

    public function scopePaid(Builder $query): Builder
    {
        return $query->where('status', LiquidationStatus::Pagada->value);
    }

    public function scopeByCode(Builder $query, string $code): Builder
    {
        return $query->where('code', strtoupper(trim($code)));
    }

    public function scopePaymentStatus(Builder $query, PaymentStatus|string $paymentStatus): Builder
    {
        $value = $paymentStatus instanceof PaymentStatus ? $paymentStatus->value : $paymentStatus;

        return $query->where('payment_status', $value);
    }

    public function scopePendingPayment(Builder $query): Builder
    {
        return $query->where('payment_status', PaymentStatus::Pendiente->value);
    }

    public function scopePaidOrExempt(Builder $query): Builder
    {
        return $query->whereIn('payment_status', [
            PaymentStatus::Pagado->value,
            PaymentStatus::Exonerado->value,
        ]);
    }

    public function scopeForWarehouse(Builder $query, ?int $warehouseId): Builder
    {
        if ($warehouseId === null) {
            return $query;
        }

        return $query->whereHas(
            'consolidation',
            static fn (Builder $subQuery): Builder => $subQuery->where('warehouse_id', $warehouseId),
        );
    }
}
