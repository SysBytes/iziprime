<?php

declare(strict_types=1);

namespace App\Filament\Portal\Widgets;

use App\Filament\Portal\Resources\PrealertResource;
use App\Models\User;
use App\Services\LockerAddressResolver;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;

class LockerInfoWidget extends Widget
{
    protected static string $view = 'filament.portal.widgets.locker-info-widget';

    protected static ?int $sort = -2;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isCliente();
    }

    public function notifyLockerCopied(): void
    {
        $user = auth()->user();
        $lockerCode = $user instanceof User && filled($user->locker_code)
            ? $user->locker_code
            : 'N/A';

        Notification::make()
            ->title('Código de casillero copiado')
            ->body("Tu código {$lockerCode} se copió al portapapeles.")
            ->icon('heroicon-o-clipboard-document-check')
            ->success()
            ->send();
    }

    public function notifyAddressCopied(): void
    {
        Notification::make()
            ->title('Dirección de EE. UU. copiada')
            ->body('La dirección completa de tu casillero en EE. UU. fue copiada al portapapeles.')
            ->icon('heroicon-o-map-pin')
            ->success()
            ->send();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        /** @var User|null $user */
        $user = auth()->user();

        $resolved = app(LockerAddressResolver::class)->resolveForUser($user);

        $hasColombiaAddress = $user !== null
            && filled($user->phone)
            && filled($user->address_co)
            && filled($user->city_co);

        return [
            ...$resolved,
            'createPrealertUrl' => PrealertResource::getUrl('create'),
            'hasColombiaAddress' => $hasColombiaAddress,
            'profileUrl' => filament()->getProfileUrl() ?? url('/portal/profile'),
        ];
    }
}
