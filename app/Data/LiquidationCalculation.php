<?php

declare(strict_types=1);

namespace App\Data;

final readonly class LiquidationCalculation
{
    public function __construct(
        public int $boxesCount,
        public float $totalWeightLb,
        public float $ratePerLbUsd,
        public float $freightUsd,
        public float $insuranceUsd,
        public float $repackUsd,
        public float $reshippingUsd,
        public float $totalUsd,
        public float $trmCop,
        public int $totalCop,
    ) {}

    /**
     * @return array{
     *     boxes_count: int,
     *     billable_weight_lb: float,
     *     rate_per_lb_usd: float,
     *     freight_usd: float,
     *     insurance_usd: float,
     *     repack_usd: float,
     *     reshipping_usd: float,
     *     total_usd: float,
     *     exchange_rate_cop: float,
     *     total_cop: int
     * }
     */
    public function toArray(): array
    {
        return [
            'boxes_count' => $this->boxesCount,
            'billable_weight_lb' => $this->totalWeightLb,
            'rate_per_lb_usd' => $this->ratePerLbUsd,
            'freight_usd' => $this->freightUsd,
            'insurance_usd' => $this->insuranceUsd,
            'repack_usd' => $this->repackUsd,
            'reshipping_usd' => $this->reshippingUsd,
            'total_usd' => $this->totalUsd,
            'exchange_rate_cop' => $this->trmCop,
            'total_cop' => $this->totalCop,
        ];
    }

    /**
     * @param  list<int>  $packageIds
     * @return array<string, mixed>
     */
    public function toSnapshot(array $packageIds = []): array
    {
        return [
            ...$this->toArray(),
            'package_ids' => array_values($packageIds),
            'rounding' => 'COP_NEAREST_PESO',
            'frozen_at' => now()->toIso8601String(),
        ];
    }
}
