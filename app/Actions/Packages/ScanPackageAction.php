<?php

declare(strict_types=1);

namespace App\Actions\Packages;

use App\Data\ScanPackageResult;
use App\Models\User;
use App\Services\PackageReceptionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

final class ScanPackageAction
{
    public function __construct(
        private readonly PackageReceptionService $receptionService,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(string $scannedCode, User $operator, array $attributes = []): ScanPackageResult
    {
        return $this->receptionService->receiveByScan($scannedCode, $operator, $attributes);
    }
}
