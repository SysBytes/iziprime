<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Actions\Packages\ScanPackageAction;
use App\Data\ScanPackageResult;
use App\Enums\Carrier;
use App\Enums\LogisticsStatus;
use App\Enums\ScanOutcome;
use App\Filament\Admin\Resources\PackageResource;
use App\Models\Package;
use App\Models\User;
use App\Services\ActiveWarehouseService;
use App\Services\OperationalSettingsService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class ScanPackagePage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-qr-code';

    protected static ?string $navigationGroup = 'Operación Bodega';

    protected static ?string $navigationLabel = 'Escáner de Bodega';

    protected static ?string $title = 'Recepción y Escaneo de Paquetes';

    protected static ?string $slug = 'escaner-bodega';

    protected static ?int $navigationSort = 2;

    protected static string $view = 'filament.admin.pages.scan-package-page';

    public string $scannedCode = '';

    public ?string $carrier = null;

    public ?string $weightLb = null;

    public ?string $lockerCodeReceived = null;

    public ?string $warehouseNotes = null;

    public bool $keepContinuousFocus = true;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $lastScan = null;

    /**
     * @var list<array<string, mixed>>
     */
    public array $recentScans = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->is_active
            && ($user->isAdmin() || $user->isBodega())
            && app(OperationalSettingsService::class)->warehouseScannerEnabled();
    }

    /**
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('view_unassociated')
                ->label('Ver Por Asociar')
                ->icon('heroicon-o-exclamation-triangle')
                ->color('warning')
                ->badge(static function (): ?string {
                    $warehouseId = app(ActiveWarehouseService::class)->activeId();
                    $count = Package::query()->forWarehouse($warehouseId)->unassociated()->count();

                    return $count > 0 ? (string) $count : null;
                })
                ->url(PackageResource::getUrl('index', ['activeTab' => 'por_asociar'])),

            Action::make('view_packages')
                ->label('Paquetes en Bodega')
                ->icon('heroicon-o-cube')
                ->color('gray')
                ->url(PackageResource::getUrl('index')),
        ];
    }

    public function processScan(ScanPackageAction $scanPackageAction): void
    {
        $operator = auth()->user();

        if (! $operator instanceof User) {
            Notification::make()
                ->title('Sesión no válida')
                ->body('Debes iniciar sesión como operador de bodega o administrador.')
                ->danger()
                ->send();

            $this->dispatch('scan-completed');

            return;
        }

        try {
            $receptionWarehouse = app(ActiveWarehouseService::class)->resolveForReception();

            $result = $scanPackageAction->execute(
                scannedCode: $this->scannedCode,
                operator: $operator,
                attributes: [
                    'warehouse_id' => $receptionWarehouse?->getKey(),
                    'carrier' => $this->carrier,
                    'weight_lb' => $this->weightLb,
                    'locker_code_received' => $this->lockerCodeReceived,
                    'warehouse_notes' => $this->warehouseNotes,
                ],
            );
        } catch (ValidationException $exception) {
            $firstError = collect($exception->errors())->flatten()->first()
                ?? 'El código escaneado no es válido.';

            Notification::make()
                ->title('Lectura inválida')
                ->body((string) $firstError)
                ->icon('heroicon-o-x-circle')
                ->danger()
                ->send();

            $this->reset('scannedCode');
            $this->dispatch('scan-completed');

            return;
        } catch (AuthorizationException $exception) {
            Notification::make()
                ->title('Acceso denegado')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            $this->dispatch('scan-completed');

            return;
        }

        $entry = $result->toHistoryEntry();
        $entry['package_url'] = $result->package !== null
            ? PackageResource::getUrl('view', ['record' => $result->package])
            : null;

        $this->lastScan = $entry;
        $this->recentScans = array_slice([$entry, ...$this->recentScans], 0, 15);

        $this->sendOutcomeNotification($result);

        $this->reset([
            'scannedCode',
            'carrier',
            'weightLb',
            'lockerCodeReceived',
            'warehouseNotes',
        ]);

        $this->dispatch('scan-completed');
    }

    public function clearRecentScans(): void
    {
        $this->recentScans = [];
        $this->lastScan = null;
        $this->dispatch('scan-completed');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $warehouseService = app(ActiveWarehouseService::class);
        $activeWarehouseId = $warehouseService->activeId();

        return [
            'carrierOptions' => Carrier::options(),
            'activeWarehouseLabel' => $warehouseService->resolveForReception()?->locationLabel() ?? 'Bodega Principal',
            'receivedTodayCount' => Package::query()
                ->forWarehouse($activeWarehouseId)
                ->whereDate('received_at', today())
                ->count(),
            'inWarehouseCount' => Package::query()
                ->forWarehouse($activeWarehouseId)
                ->status(LogisticsStatus::EnBodega)
                ->count(),
            'unassociatedCount' => Package::query()
                ->forWarehouse($activeWarehouseId)
                ->unassociated()
                ->count(),
            'unassociatedUrl' => PackageResource::getUrl('index', ['activeTab' => 'por_asociar']),
        ];
    }

    private function sendOutcomeNotification(ScanPackageResult $result): void
    {
        $notification = Notification::make()
            ->title($result->title)
            ->body($result->message);

        match ($result->outcome) {
            ScanOutcome::MatchedPrealert => $notification
                ->icon('heroicon-o-check-circle')
                ->success(),
            ScanOutcome::UnassociatedCreated => $notification
                ->icon('heroicon-o-exclamation-triangle')
                ->warning(),
            ScanOutcome::SecondaryTrackingDetected => $notification
                ->icon('heroicon-o-arrow-path-rounded-square')
                ->warning()
                ->persistent(),
            ScanOutcome::DuplicateBlocked => $notification
                ->icon('heroicon-o-no-symbol')
                ->danger()
                ->persistent(),
        };

        $notification->send();
    }
}
