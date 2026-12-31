<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\Admin\Widgets\PendingPackagesWidget;
use App\Filament\Admin\Widgets\WarehouseStatsWidget;
use App\Models\User;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\MaxWidth;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('backoffice')
            ->login()
            ->profile(isSimple: false)
            ->darkMode(false)
            ->topNavigation()
            ->maxContentWidth(MaxWidth::Full)
            ->brandName('IZIPrime')
            ->brandLogo(static fn (): View => view('filament.admin.components.brand-logo'))
            ->brandLogoHeight('auto')
            ->colors([
                'primary' => Color::Blue,
                'blue' => Color::Blue,
                'info' => Color::Blue,
                'indigo' => Color::Indigo,
                'gray' => Color::Slate,
                'success' => Color::Emerald,
                'warning' => Color::Amber,
                'danger' => Color::Rose,
            ])
            ->navigationGroups([
                NavigationGroup::make('Operación Bodega'),
                NavigationGroup::make('Guías'),
                NavigationGroup::make('Facturación'),
                NavigationGroup::make('Administración'),
            ])
            ->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\\Filament\\Admin\\Resources')
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\\Filament\\Admin\\Pages')
            ->pages([
                Pages\Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Admin/Widgets'), for: 'App\\Filament\\Admin\\Widgets')
            ->widgets([
                WarehouseStatsWidget::class,
                PendingPackagesWidget::class,
            ])
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                static fn (): View => view('filament.admin.styles.two-row-topbar'),
            )
            ->renderHook(
                PanelsRenderHook::SCRIPTS_AFTER,
                static fn (): View => view('filament.shared.livewire-expired-handler', ['panel' => 'admin']),
            )
            ->renderHook(
                PanelsRenderHook::USER_MENU_BEFORE,
                static function (): string {
                    $user = auth()->user();

                    if (! $user instanceof User || ! $user->is_active || (! $user->isAdmin() && ! $user->isBodega())) {
                        return '';
                    }

                    return Blade::render("@livewire('admin.warehouse-switcher')");
                },
            )
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
