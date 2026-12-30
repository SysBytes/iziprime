<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ScanOutcome;
use App\Models\Package;
use App\Models\Prealert;
use App\Models\Shipment;

final readonly class ScanPackageResult
{
    public function __construct(
        public ScanOutcome $outcome,
        public string $scannedCode,
        public string $title,
        public string $message,
        public ?Package $package = null,
        public ?Prealert $prealert = null,
        public ?Shipment $shipment = null,
    ) {}

    public function severity(): string
    {
        return $this->outcome->severity();
    }

    public function isBlocked(): bool
    {
        return match ($this->outcome) {
            ScanOutcome::DuplicateBlocked, ScanOutcome::SecondaryTrackingDetected => true,
            ScanOutcome::MatchedPrealert, ScanOutcome::UnassociatedCreated => false,
        };
    }

    /**
     * @return array{
     *     outcome: string,
     *     outcome_label: string,
     *     severity: string,
     *     scanned_code: string,
     *     title: string,
     *     message: string,
     *     package_id: ?int,
     *     warehouse_code: ?string,
     *     tracking_number: ?string,
     *     locker_code: ?string,
     *     client_name: ?string,
     *     status_label: ?string,
     *     scanned_at: string
     * }
     */
    public function toHistoryEntry(): array
    {
        $package = $this->package;

        return [
            'outcome' => $this->outcome->value,
            'outcome_label' => $this->outcome->label(),
            'severity' => $this->severity(),
            'scanned_code' => $this->scannedCode,
            'title' => $this->title,
            'message' => $this->message,
            'package_id' => $package?->getKey(),
            'warehouse_code' => $package?->warehouse_code,
            'tracking_number' => $package?->tracking_number ?? $this->shipment?->tracking_number,
            'locker_code' => $package?->user?->locker_code ?? $package?->locker_code_received,
            'client_name' => $package?->user?->name,
            'status_label' => $package?->status?->label(),
            'scanned_at' => now()->format('H:i:s'),
        ];
    }
}
