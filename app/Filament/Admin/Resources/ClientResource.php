<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Enums\UserRole;
use App\Filament\Admin\Resources\ClientResource\Pages;
use App\Models\ClientType;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class ClientResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'clients';

    protected static ?string $navigationIcon = 'heroicon-o-identification';

    protected static ?string $navigationGroup = 'Administración';

    protected static ?string $navigationLabel = 'Clientes';

    protected static ?string $modelLabel = 'Cliente';

    protected static ?string $pluralModelLabel = 'Clientes';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'locker_code';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->is_active && $user->isAdmin();
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return static::canAccess();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canAccess()
            && $record instanceof User
            && $record->isCliente();
    }

    public static function canDelete(Model $record): bool
    {
        return static::canAccess()
            && $record instanceof User
            && $record->isCliente()
            && ! $record->packages()->exists()
            && ! $record->prealerts()->exists();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->clientes()
            ->with(['clientType.warehouse'])
            ->withCount('packages');
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()
            ->clientes()
            ->with(['clientType.warehouse']);
    }

    /**
     * @return list<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return [
            'locker_code',
            'name',
            'email',
            'phone',
            'city_co',
        ];
    }

    /**
     * @param  User  $record
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return [
            'Nombre' => $record->name,
            'Tipo' => $record->clientType?->name ?? 'Estándar',
            'Bodega EE. UU.' => $record->clientType?->warehouse?->shortLabel() ?? '—',
        ];
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Cuenta del Cliente y Acceso al Portal')
                    ->description('Credenciales del cliente para ingresar a /portal.')
                    ->icon('heroicon-o-user-circle')
                    ->schema([
                        Forms\Components\Grid::make(3)
                            ->schema([
                                Forms\Components\TextInput::make('name')
                                    ->label('Nombre Completo')
                                    ->required()
                                    ->maxLength(255)
                                    ->prefixIcon('heroicon-o-user')
                                    ->placeholder('Ej: Carlos Ramírez'),

                                Forms\Components\TextInput::make('email')
                                    ->label('Correo Electrónico')
                                    ->email()
                                    ->required()
                                    ->maxLength(255)
                                    ->unique(ignoreRecord: true)
                                    ->validationAttribute('correo electrónico')
                                    ->validationMessages([
                                        'unique' => 'Correo electrónico ya registrado',
                                    ])
                                    ->prefixIcon('heroicon-o-envelope')
                                    ->placeholder('cliente@correo.com'),

                                Forms\Components\Toggle::make('is_active')
                                    ->label('Cliente Activo')
                                    ->default(true)
                                    ->inline(false)
                                    ->helperText('Permite o suspende su ingreso al portal de casillero.'),
                            ]),

                        Forms\Components\Grid::make(2)
                            ->schema([
                                Forms\Components\TextInput::make('password')
                                    ->label('Contraseña')
                                    ->password()
                                    ->revealable()
                                    ->autocomplete('new-password')
                                    ->required(static fn (string $operation): bool => $operation === 'create')
                                    ->rule(Password::default())
                                    ->dehydrated(static fn (?string $state): bool => filled($state))
                                    ->prefixIcon('heroicon-o-lock-closed')
                                    ->helperText('En edición, déjala vacía para mantener la contraseña actual.'),

                                Forms\Components\TextInput::make('password_confirmation')
                                    ->label('Confirmar Contraseña')
                                    ->password()
                                    ->revealable()
                                    ->autocomplete('new-password')
                                    ->required(static fn (string $operation, Get $get): bool => $operation === 'create' || filled($get('password')))
                                    ->same('password')
                                    ->dehydrated(false)
                                    ->prefixIcon('heroicon-o-lock-closed'),
                            ]),
                    ]),

                Forms\Components\Section::make('Casillero Internacional y Bodega en EE. UU.')
                    ->description('El tipo de cliente define la bodega física en EE. UU. donde el cliente debe enviar sus compras.')
                    ->icon('heroicon-o-building-storefront')
                    ->schema([
                        Forms\Components\Grid::make(2)
                            ->schema([
                                Forms\Components\TextInput::make('locker_code')
                                    ->label('Código de Casillero')
                                    ->disabled()
                                    ->dehydrated(false)
                                    ->prefixIcon('heroicon-o-hashtag')
                                    ->placeholder('Se asigna automáticamente al crear (IZP-XXXX)')
                                    ->helperText('Código único generado automáticamente para identificar sus paquetes.'),

                                Forms\Components\Select::make('client_type_id')
                                    ->label('Tipo de Cliente (Bodega EE. UU.)')
                                    ->required()
                                    ->native(false)
                                    ->searchable()
                                    ->prefixIcon('heroicon-o-tag')
                                    ->options(static fn (): array => ClientType::query()
                                        ->with('warehouse')
                                        ->active()
                                        ->orderByDesc('is_default')
                                        ->orderBy('name')
                                        ->get()
                                        ->mapWithKeys(static function (ClientType $type): array {
                                            $warehouseText = $type->warehouse !== null
                                                ? "{$type->warehouse->code} · {$type->warehouse->city}"
                                                : 'Bodega principal';

                                            return [$type->getKey() => "{$type->name} ({$warehouseText})"];
                                        })
                                        ->all())
                                    ->default(static fn (): ?int => ClientType::resolveDefault()?->getKey())
                                    ->helperText('Al cambiar el tipo, el cliente verá inmediatamente la dirección de la nueva bodega en /portal.'),
                            ]),
                    ]),

                Forms\Components\Section::make('Entrega en Colombia')
                    ->description('Datos de destino nacional para despachar sus envíos.')
                    ->icon('heroicon-o-map-pin')
                    ->schema([
                        Forms\Components\Grid::make(3)
                            ->schema([
                                Forms\Components\TextInput::make('phone')
                                    ->label('Teléfono / WhatsApp')
                                    ->tel()
                                    ->maxLength(30)
                                    ->prefixIcon('heroicon-o-phone')
                                    ->placeholder('+57 300 123 4567'),

                                Forms\Components\TextInput::make('city_co')
                                    ->label('Ciudad en Colombia')
                                    ->maxLength(120)
                                    ->prefixIcon('heroicon-o-building-office-2')
                                    ->placeholder('Bogotá D.C., Medellín, Cali'),

                                Forms\Components\TextInput::make('address_co')
                                    ->label('Dirección en Colombia')
                                    ->maxLength(255)
                                    ->prefixIcon('heroicon-o-map-pin')
                                    ->placeholder('Calle 100 # 15-20 Apto 402'),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('locker_code')
                    ->label('Casillero / Tipo')
                    ->badge()
                    ->color('blue')
                    ->placeholder('Pendiente')
                    ->description(static function (User $record): string {
                        $typeName = $record->clientType?->name ?? 'Estándar';
                        $warehouseCode = $record->clientType?->warehouse?->code;

                        return filled($warehouseCode)
                            ? "{$typeName} · {$warehouseCode}"
                            : $typeName;
                    })
                    ->searchable()
                    ->sortable()
                    ->copyable(),

                Tables\Columns\TextColumn::make('name')
                    ->label('Cliente')
                    ->description(static fn (User $record): string => $record->email)
                    ->searchable(['name', 'email'])
                    ->sortable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('city_co')
                    ->label('Destino CO / Tel.')
                    ->placeholder('Sin completar')
                    ->formatStateUsing(static fn (?string $state): string => $state !== null ? Str::limit($state, 20) : 'Sin completar')
                    ->description(static fn (User $record): ?string => $record->phone)
                    ->searchable(['city_co', 'phone'])
                    ->toggleable(),

                Tables\Columns\TextColumn::make('packages_count')
                    ->label('Paquetes')
                    ->alignCenter()
                    ->sortable(),

                Tables\Columns\IconColumn::make('is_active')
                    ->label('Activo')
                    ->boolean()
                    ->alignCenter()
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('client_type_id')
                    ->label('Tipo de Cliente')
                    ->relationship('clientType', 'name'),

                Tables\Filters\TernaryFilter::make('is_active')
                    ->label('Estado')
                    ->placeholder('Todos')
                    ->trueLabel('Solo activos')
                    ->falseLabel('Solo inactivos'),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->icon('heroicon-o-pencil-square')
                    ->iconButton()
                    ->tooltip('Editar cliente y casillero'),
            ])
            ->bulkActions([]);
    }

    /**
     * @return array<string, \Filament\Resources\Pages\PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListClients::route('/'),
            'create' => Pages\CreateClient::route('/create'),
            'edit' => Pages\EditClient::route('/{record}/edit'),
        ];
    }
}
