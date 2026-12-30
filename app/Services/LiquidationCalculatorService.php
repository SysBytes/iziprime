<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\LiquidationCalculation;
use App\Enums\LiquidationStatus;
use App\Enums\PaymentStatus;
use App\Models\Package;
use App\Models\User;
use App\Models\Liquidation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class LiquidationCalculatorService
{
    /**
     * Calcula los montos financieros en USD y COP (redondeado al peso entero).
     */
    public function calculate(
        int $boxesCount,
        float|int|string $totalWeightLb,
        float|int|string $ratePerLbUsd,
        float|int|string $insuranceUsd = 0,
        float|int|string $repackUsd = 0,
        float|int|string $reshippingUsd = 0,
        float|int|string $trmCop = 0,
    ): LiquidationCalculation {
        if ($boxesCount < 1) {
            throw new InvalidArgumentException('La cantidad de cajas debe ser al menos 1.');
        }

        $weight = round(max(0.0, (float) $totalWeightLb), 2);
        $rate = round(max(0.0, (float) $ratePerLbUsd), 2);
        $insurance = round(max(0.0, (float) $insuranceUsd), 2);
        $repack = round(max(0.0, (float) $repackUsd), 2);
        $reshipping = round(max(0.0, (float) $reshippingUsd), 2);
        $trm = round(max(0.0, (float) $trmCop), 2);

        $freightUsd = round($weight * $rate, 2);
        $totalUsd = round($freightUsd + $insurance + $repack + $reshipping, 2);
        $totalCop = (int) round($totalUsd * $trm, 0);

        return new LiquidationCalculation(
            boxesCount: $boxesCount,
            totalWeightLb: $weight,
            ratePerLbUsd: $rate,
            freightUsd: $freightUsd,
            insuranceUsd: $insurance,
            repackUsd: $repack,
            reshippingUsd: $reshipping,
            totalUsd: $totalUsd,
            trmCop: $trm,
            totalCop: $totalCop,
        );
    }

    /**
     * Calcula la liquidación a partir de una colección o iterable de paquetes.
     *
     * @param  iterable<int, Package>  $packages
     */
    public function calculateForPackages(
        iterable $packages,
        float|int|string $ratePerLbUsd,
        float|int|string $insuranceUsd = 0,
        float|int|string $repackUsd = 0,
        float|int|string $reshippingUsd = 0,
        float|int|string $trmCop = 0,
        ?float $overrideWeightLb = null,
    ): LiquidationCalculation {
        $boxesCount = 0;
        $computedWeight = 0.0;

        foreach ($packages as $package) {
            $boxesCount++;
            $computedWeight += $package->billableWeightLb();
        }

        $effectiveWeight = $overrideWeightLb !== null && $overrideWeightLb > 0
            ? $overrideWeightLb
            : $computedWeight;

        return $this->calculate(
            boxesCount: max(1, $boxesCount),
            totalWeightLb: $effectiveWeight,
            ratePerLbUsd: $ratePerLbUsd,
            insuranceUsd: $insuranceUsd,
            repackUsd: $repackUsd,
            reshippingUsd: $reshippingUsd,
            trmCop: $trmCop,
        );
    }

    /**
     * Recalcula y congela una liquidación existente dentro de DB::transaction.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function recalculateLiquidation(Liquidation $liquidation, User $operator, array $data): Liquidation
    {
        $this->ensureAuthorizedOperator($operator);

        $validated = $this->validateRecalculationInput($data);

        return DB::transaction(function () use ($liquidation, $operator, $validated): Liquidation {
            $locked = Liquidation::query()
                ->whereKey($liquidation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === LiquidationStatus::Anulada) {
                throw ValidationException::withMessages([
                    'status' => "La liquidación {$locked->code} está anulada y no puede recalcularse.",
                ]);
            }

            $calculation = $this->calculate(
                boxesCount: $validated['boxes_count'],
                totalWeightLb: $validated['billable_weight_lb'],
                ratePerLbUsd: $validated['rate_per_lb_usd'],
                insuranceUsd: $validated['insurance_usd'],
                repackUsd: $validated['repack_usd'],
                reshippingUsd: $validated['reshipping_usd'],
                trmCop: $validated['exchange_rate_cop'],
            );

            $paymentStatus = PaymentStatus::from($validated['payment_status']);
            $existingPackageIds = is_array($locked->calculation_snapshot['package_ids'] ?? null)
                ? array_map('intval', $locked->calculation_snapshot['package_ids'])
                : [];

            $now = now();

            $locked->fill([
                'liquidated_by' => $operator->getKey(),
                'boxes_count' => $calculation->boxesCount,
                'billable_weight_lb' => $calculation->totalWeightLb,
                'rate_per_lb_usd' => $calculation->ratePerLbUsd,
                'freight_usd' => $calculation->freightUsd,
                'insurance_usd' => $calculation->insuranceUsd,
                'repack_usd' => $calculation->repackUsd,
                'reshipping_usd' => $calculation->reshippingUsd,
                'total_usd' => $calculation->totalUsd,
                'exchange_rate_cop' => $calculation->trmCop,
                'total_cop' => $calculation->totalCop,
                'payment_status' => $paymentStatus,
                'status' => $this->resolveLiquidationStatusForPayment($paymentStatus),
                'payment_method' => $validated['payment_method'],
                'payment_reference' => $validated['payment_reference'],
                'content_description' => $validated['content_description'],
                'notes' => $validated['notes'],
                'paid_at' => $this->resolvePaidAt($paymentStatus, $locked->paid_at),
                'frozen_at' => $now,
                'calculation_snapshot' => [
                    ...$calculation->toSnapshot($existingPackageIds),
                    'recalculated_by' => $operator->getKey(),
                ],
            ]);

            $locked->save();

            if ($locked->consolidation_id !== null) {
                $locked->consolidation()->update([
                    'billable_weight_lb' => $calculation->totalWeightLb,
                    'content_description' => $validated['content_description'],
                ]);
            }

            return $locked->fresh(['user', 'consolidation']) ?? $locked;
        }, attempts: 5);
    }

    /**
     * Actualiza únicamente el estado de pago y soporte de una liquidación dentro de DB::transaction.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function updatePaymentStatus(
        Liquidation $liquidation,
        PaymentStatus $paymentStatus,
        User $operator,
        ?string $paymentMethod = null,
        ?string $paymentReference = null,
        ?string $notes = null,
    ): Liquidation {
        $this->ensureAuthorizedOperator($operator);

        return DB::transaction(function () use (
            $liquidation,
            $paymentStatus,
            $operator,
            $paymentMethod,
            $paymentReference,
            $notes,
        ): Liquidation {
            $locked = Liquidation::query()
                ->whereKey($liquidation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === LiquidationStatus::Anulada) {
                throw ValidationException::withMessages([
                    'payment_status' => "La liquidación {$locked->code} está anulada y no admite cambios de pago.",
                ]);
            }

            $cleanMethod = $paymentMethod !== null && trim($paymentMethod) !== ''
                ? trim($paymentMethod)
                : $locked->payment_method;
            $cleanReference = $paymentReference !== null && trim($paymentReference) !== ''
                ? trim($paymentReference)
                : $locked->payment_reference;
            $cleanNotes = $notes !== null && trim($notes) !== ''
                ? trim($notes)
                : $locked->notes;

            $locked->fill([
                'liquidated_by' => $operator->getKey(),
                'payment_status' => $paymentStatus,
                'status' => $this->resolveLiquidationStatusForPayment($paymentStatus),
                'payment_method' => $paymentStatus === PaymentStatus::Pendiente ? null : $cleanMethod,
                'payment_reference' => $paymentStatus === PaymentStatus::Pendiente ? null : $cleanReference,
                'paid_at' => $this->resolvePaidAt($paymentStatus, $locked->paid_at),
                'notes' => $cleanNotes,
            ]);

            $locked->save();

            return $locked->fresh(['user', 'consolidation']) ?? $locked;
        }, attempts: 5);
    }

    /**
     * @throws AuthorizationException
     */
    private function ensureAuthorizedOperator(User $operator): void
    {
        if (! $operator->is_active || (! $operator->isAdmin() && ! $operator->isBodega())) {
            throw new AuthorizationException('Solo usuarios activos con rol admin o bodega pueden gestionar liquidaciones.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{
     *     boxes_count: int,
     *     billable_weight_lb: float,
     *     rate_per_lb_usd: float,
     *     insurance_usd: float,
     *     repack_usd: float,
     *     reshipping_usd: float,
     *     exchange_rate_cop: float,
     *     payment_status: string,
     *     payment_method: ?string,
     *     payment_reference: ?string,
     *     content_description: ?string,
     *     notes: ?string
     * }
     *
     * @throws ValidationException
     */
    private function validateRecalculationInput(array $data): array
    {
        $normalized = [
            'boxes_count' => $data['boxes_count'] ?? 1,
            'billable_weight_lb' => $data['billable_weight_lb'] ?? 0,
            'rate_per_lb_usd' => $data['rate_per_lb_usd'] ?? 0,
            'insurance_usd' => $data['insurance_usd'] ?? 0,
            'repack_usd' => $data['repack_usd'] ?? 0,
            'reshipping_usd' => $data['reshipping_usd'] ?? 0,
            'exchange_rate_cop' => $data['exchange_rate_cop'] ?? 0,
            'payment_status' => $data['payment_status'] instanceof PaymentStatus
                ? $data['payment_status']->value
                : (string) ($data['payment_status'] ?? PaymentStatus::Pendiente->value),
            'payment_method' => isset($data['payment_method']) && trim((string) $data['payment_method']) !== ''
                ? trim((string) $data['payment_method'])
                : null,
            'payment_reference' => isset($data['payment_reference']) && trim((string) $data['payment_reference']) !== ''
                ? trim((string) $data['payment_reference'])
                : null,
            'content_description' => isset($data['content_description']) && trim((string) $data['content_description']) !== ''
                ? trim((string) $data['content_description'])
                : null,
            'notes' => isset($data['notes']) && trim((string) $data['notes']) !== ''
                ? trim((string) $data['notes'])
                : null,
        ];

        $validator = Validator::make(
            $normalized,
            [
                'boxes_count' => ['required', 'integer', 'min:1', 'max:999'],
                'billable_weight_lb' => ['required', 'numeric', 'min:0.01', 'max:99999.99'],
                'rate_per_lb_usd' => ['required', 'numeric', 'min:0', 'max:9999.99'],
                'insurance_usd' => ['required', 'numeric', 'min:0', 'max:99999.99'],
                'repack_usd' => ['required', 'numeric', 'min:0', 'max:99999.99'],
                'reshipping_usd' => ['required', 'numeric', 'min:0', 'max:99999.99'],
                'exchange_rate_cop' => ['required', 'numeric', 'min:1', 'max:99999.99'],
                'payment_status' => ['required', 'string', Rule::in(PaymentStatus::values())],
                'payment_method' => ['nullable', 'string', 'max:60'],
                'payment_reference' => ['nullable', 'string', 'max:120'],
                'content_description' => ['nullable', 'string', 'max:2000'],
                'notes' => ['nullable', 'string', 'max:2000'],
            ],
            [
                'boxes_count.min' => 'La cantidad de cajas debe ser al menos 1.',
                'billable_weight_lb.min' => 'El peso facturable en libras debe ser mayor a 0.',
                'exchange_rate_cop.min' => 'La TRM aplicada debe ser mayor a 0 COP.',
                'payment_status.in' => 'El estado de pago seleccionado no es válido.',
            ],
        );

        /** @var array<string, mixed> $clean */
        $clean = $validator->validate();

        return [
            'boxes_count' => (int) $clean['boxes_count'],
            'billable_weight_lb' => round((float) $clean['billable_weight_lb'], 2),
            'rate_per_lb_usd' => round((float) $clean['rate_per_lb_usd'], 2),
            'insurance_usd' => round((float) $clean['insurance_usd'], 2),
            'repack_usd' => round((float) $clean['repack_usd'], 2),
            'reshipping_usd' => round((float) $clean['reshipping_usd'], 2),
            'exchange_rate_cop' => round((float) $clean['exchange_rate_cop'], 2),
            'payment_status' => (string) $clean['payment_status'],
            'payment_method' => $clean['payment_method'] !== null ? (string) $clean['payment_method'] : null,
            'payment_reference' => $clean['payment_reference'] !== null ? (string) $clean['payment_reference'] : null,
            'content_description' => $clean['content_description'] !== null ? (string) $clean['content_description'] : null,
            'notes' => $clean['notes'] !== null ? (string) $clean['notes'] : null,
        ];
    }

    private function resolveLiquidationStatusForPayment(PaymentStatus $paymentStatus): LiquidationStatus
    {
        return match ($paymentStatus) {
            PaymentStatus::Pendiente => LiquidationStatus::Pendiente,
            PaymentStatus::Pagado, PaymentStatus::Exonerado => LiquidationStatus::Pagada,
        };
    }

    private function resolvePaidAt(PaymentStatus $paymentStatus, ?\Illuminate\Support\Carbon $currentPaidAt): ?\Illuminate\Support\Carbon
    {
        return match ($paymentStatus) {
            PaymentStatus::Pendiente => null,
            PaymentStatus::Pagado, PaymentStatus::Exonerado => $currentPaidAt ?? now(),
        };
    }
}
