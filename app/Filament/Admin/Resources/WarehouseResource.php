<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\WarehouseResource\Pages;
use App\Models\User;
use App\Models\Warehouse;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class WarehouseResource extends Resource
{
    protected static ?string $model = Warehouse::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?string $navigationGroup = 'Administración';

    protected static ?string $navigationLabel = 'Bodegas';

    protected static ?string $modelLabel = 'Bodega';

    protected static ?string $pluralModelLabel = 'Bodegas';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'name';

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
        return static::canAccess();
    }

    public static function canDelete(Model $record): bool
    {
        if (! static::canAccess() || ! $record instanceof Warehouse) {
            return false;
        }

        return ! $record->is_default
            && ! $record->packages()->exists()
            && ! $record->clientTypes()->exists();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount(['clientTypes', 'packages']);
    }

    /**
     * @return list<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return [
            'code',
            'name',
            'city',
            'street',
        ];
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Identificación de la Bodega')
                    ->description('Código operativo de la bodega en EE. UU. y su disponibilidad en el sistema.')
                    ->icon('heroicon-o-building-storefront')
                    ->schema([
                        Forms\Components\Grid::make(2)
                            ->schema([
                                Forms\Components\TextInput::make('code')
                                    ->label('Código de Bodega')
                                    ->required()
                                    ->maxLength(20)
                                    ->unique(ignoreRecord: true)
                                    ->prefixIcon('heroicon-o-hashtag')
                                    ->placeholder('Ej: MIA-01, DOR-02')
                                    ->extraInputAttributes(['style' => 'text-transform: uppercase'])
                                    ->dehydrateStateUsing(static fn (string $state): string => strtoupper(trim($state)))
                                    ->helperText('Identificador corto visible en el selector superior de bodegas.'),

                                Forms\Components\TextInput::make('name')
                                    ->label('Nombre Comercial de la Bodega')
                                    ->required()
                                    ->maxLength(120)
                                    ->prefixIcon('heroicon-o-building-office-2')
                                    ->placeholder('Ej: IZIPrime Logistics Miami'),
                            ]),

                        Forms\Components\Grid::make(2)
                            ->schema([
                                Forms\Components\Toggle::make('is_default')
                                    ->label('Bodega Principal por Defecto')
                                    ->inline(false)
                                    ->helperText('Se usa como respaldo automático cuando un tipo de cliente no tiene bodega específica.'),

                                Forms\Components\Toggle::make('is_active')
                                    ->label('Bodega Activa')
                                    ->default(true)
                                    ->inline(false)
                                    ->helperText('Solo las bodegas activas aparecen en el selector operativo y en recepción.'),
                            ]),
                    ]),

                Forms\Components\Section::make('Dirección Física en EE. UU.')
                    ->description('Esta dirección se mostrará automáticamente a los clientes cuyo tipo de cliente apunte a esta bodega.')
                    ->icon('heroicon-o-map-pin')
                    ->schema([
                        Forms\Components\Grid::make(3)
                            ->schema([
                                Forms\Components\TextInput::make('street')
                                    ->label('Dirección (Línea 1)')
                                    ->required()
                                    ->maxLength(255)
                                    ->prefixIcon('heroicon-o-map-pin')
                                    ->placeholder('Ej: 8450 NW 70th St')
                                    ->columnSpan(2),

                                Forms\Components\TextInput::make('suite_prefix')
                                    ->label('Suite / Bodega (Línea 2)')
                                    ->maxLength(80)
                                    ->prefixIcon('heroicon-o-inbox')
                                    ->placeholder('Ej: Suite 102'),

                                Forms\Components\TextInput::make('city')
                                    ->label('Ciudad')
                                    ->required()
                                    ->maxLength(100)
                                    ->placeholder('Ej: Miami'),

                                Forms\Components\TextInput::make('state')
                                    ->label('Estado')
                                    ->required()
                                    ->maxLength(50)
                                    ->placeholder('Ej: FL'),

                                Forms\Components\TextInput::make('zip_code')
                                    ->label('Código Postal (ZIP)')
                                    ->required()
                                    ->maxLength(20)
                                    ->placeholder('Ej: 33166'),

                                Forms\Components\TextInput::make('country')
                                    ->label('País')
                                    ->required()
                                    ->default('Estados Unidos')
                                    ->maxLength(80),

                                Forms\Components\TextInput::make('phone')
                                    ->label('Teléfono de Bodega')
                                    ->tel()
                                    ->maxLength(40)
                                    ->prefixIcon('heroicon-o-phone')
                                    ->placeholder('Ej: +1 (305) 555-0199'),

                                Forms\Components\TextInput::make('receiving_hours')
                                    ->label('Horario de Recepción')
                                    ->maxLength(150)
                                    ->prefixIcon('heroicon-o-clock')
                                    ->placeholder('Ej: Lunes a Viernes · 9:00 AM – 5:30 PM EST'),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('is_default', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('code')
                    ->label('Bodega')
                    ->badge()
                    ->color('blue')
                    ->description(static fn (Warehouse $record): string => $record->name)
                    ->searchable(['code', 'name'])
                    ->sortable(),

                Tables\Columns\TextColumn::make('street')
                    ->label('Dirección EE. UU.')
                    ->description(static fn (Warehouse $record): string => trim(
                        implode(' · ', array_filter([$record->suite_prefix, "{$record->city}, {$record->state} {$record->zip_code}"])),
                    ))
                    ->searchable(['street', 'city', 'zip_code']),

                Tables\Columns\TextColumn::make('client_types_count')
                    ->label('Tipos / Paquetes')
                    ->formatStateUsing(static fn (int $state, Warehouse $record): string => "{$state} tipos · {$record->packages_count} paq.")
                    ->alignCenter(),

                Tables\Columns\IconColumn::make('is_default')
                    ->label('Principal')
                    ->boolean()
                    ->alignCenter()
                    ->sortable(),

                Tables\Columns\IconColumn::make('is_active')
                    ->label('Activa')
                    ->boolean()
                    ->alignCenter()
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active')
                    ->label('Estado')
                    ->placeholder('Todas')
                    ->trueLabel('Solo activas')
                    ->falseLabel('Solo inactivas'),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->icon('heroicon-o-pencil-square')
                    ->iconButton()
                    ->tooltip('Editar bodega'),
            ])
            ->bulkActions([]);
    }

    /**
     * @return array<string, \Filament\Resources\Pages\PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListWarehouses::route('/'),
            'create' => Pages\CreateWarehouse::route('/create'),
            'edit' => Pages\EditWarehouse::route('/{record}/edit'),
        ];
    }
}
