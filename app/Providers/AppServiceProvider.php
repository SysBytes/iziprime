<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\LockerAssignmentService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(LockerAssignmentService::class);
    }

    public function boot(): void
    {
        // UserObserver se registra mediante el atributo #[ObservedBy] en App\Models\User.
    }
}
