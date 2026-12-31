<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Models\User;
use App\Services\OperationalSettingsService;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Auth\Access\AuthorizationException;

class OperationalSettingsPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationGroup = 'Administración';

    protected static ?string $navigationLabel = 'Configuración';

    protected static ?string $title = 'Configuración Operativa';

    protected static ?string $slug = 'configuracion-operativa';

    protected static ?int $navigationSort = 5;

    protected static string $view = 'filament.admin.pages.operational-settings-page';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->is_active
            && $user->isAdmin();
    }

    public function mount(OperationalSettingsService $settings): void
    {
        $this->form->fill($settings->all());
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview_coming_soon')
                ->label('Vista previa Coming Soon')
                ->icon('heroicon-o-sparkles')
                ->color('gray')
                ->url(static fn (): string => route('site.coming-soon'))
                ->openUrlInNewTab(),

            Action::make('preview_live_site')
                ->label('Ver sitio completo')
                ->icon('heroicon-o-globe-alt')
                ->color('gray')
                ->url(static fn (): string => route('home', ['preview' => 1]))
                ->openUrlInNewTab(),
        ];
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                Forms\Components\Section::make('Sitio Web Público y Modo Lanzamiento')
                    ->description('Controla si el dominio público muestra el sitio comercial completo o la landing dinámica de Próximamente (Coming Soon).')
                    ->icon('heroicon-o-globe-alt')
                    ->schema([
                        Forms\Components\Grid::make(2)
                            ->schema([
                                Forms\Components\Toggle::make('enable_coming_soon')
                                    ->label('Activar Landing "Coming Soon" (Próximamente)')
                                    ->helperText('Cuando está activo, los visitantes del sitio público verán la portada de lanzamiento. Los paneles /portal y /backoffice siguen funcionando con normalidad.')
                                    ->live()
                                    ->inline(false),

                                Forms\Components\DateTimePicker::make('coming_soon_launch_date')
                                    ->label('Fecha estimada de lanzamiento (Opcional)')
                                    ->helperText('Si defines una fecha futura, la landing mostrará una cuenta regresiva en vivo (días, horas, minutos y segundos).')
                                    ->seconds(false)
                                    ->placeholder('Ej. Selecciona fecha y hora de apertura')
                                    ->visible(static fn (Get $get): bool => (bool) $get('enable_coming_soon')),
                            ]),
                    ]),

                Forms\Components\Section::make('Operación en Bodega y Guías Propias')
                    ->description('Activa o desactiva módulos propios de bodega. Mientras operes 100% con ControlBox, pueden permanecer deshabilitados.')
                    ->icon('heroicon-o-wrench-screwdriver')
                    ->schema([
                        Forms\Components\Grid::make(2)
                            ->schema([
                                Forms\Components\Toggle::make('enable_warehouse_scanner')
                                    ->label('Habilitar Operación de Bodega (Paquetes y Escáner)')
                                    ->helperText('Muestra el menú Operación Bodega (Paquetes en Bodega y Escáner de códigos de barras/QR) para recepción física en EE. UU.')
                                    ->inline(false),

                                Forms\Components\Toggle::make('enable_own_guides')
                                    ->label('Habilitar Generación de Guías Propias y Consolidación Manual')
                                    ->helperText('Activa la creación manual de consolidaciones y la generación de guías propias (IZPCO-XXXXX) en /backoffice.')
                                    ->inline(false),
                            ]),
                    ]),

                Forms\Components\Section::make('Integración ControlBox (Importación de Guías)')
                    ->description('Define cómo ingresan las guías consolidadas desde ControlBox al sistema.')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->schema([
                        Forms\Components\Grid::make(2)
                            ->schema([
                                Forms\Components\Toggle::make('enable_controlbox_excel')
                                    ->label('Importación de Guías ControlBox vía Excel (.xls / .xlsx)')
                                    ->helperText('Habilita la carga masiva desde archivos exportados por ControlBox en el menú Guías.')
                                    ->inline(false),

                                Forms\Components\Toggle::make('enable_controlbox_api')
                                    ->label('Importación de Guías ControlBox vía API (Próximamente)')
                                    ->helperText('Prepara el sistema para sincronizar automáticamente guías desde la API de ControlBox.')
                                    ->live()
                                    ->inline(false),
                            ]),

                        Forms\Components\TextInput::make('controlbox_api_url')
                            ->label('Endpoint API ControlBox (Opcional)')
                            ->url()
                            ->maxLength(255)
                            ->placeholder('https://api.controlbox.ejemplo/v1/guias')
                            ->helperText('Se utilizará cuando se complete la integración directa por API.')
                            ->visible(static fn (Get $get): bool => (bool) $get('enable_controlbox_api')),
                    ]),
            ]);
    }

    public function save(OperationalSettingsService $settings): void
    {
        $operator = auth()->user();

        if (! $operator instanceof User) {
            Notification::make()
                ->title('Sesión no válida')
                ->danger()
                ->send();

            return;
        }

        try {
            $state = $this->form->getState();
            $settings->update($state, $operator);

            Notification::make()
                ->title('Configuración actualizada')
                ->body('Los ajustes del sitio web y módulos operativos se aplicaron inmediatamente.')
                ->icon('heroicon-o-check-circle')
                ->success()
                ->send();

            $this->redirect(static::getUrl());
        } catch (AuthorizationException $exception) {
            Notification::make()
                ->title('Acceso denegado')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }
}
