<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\ClientTypeResource\Pages;
use App\Models\ClientType;
use App\Models\User;
use App\Models\Warehouse;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ClientTypeResource extends Resource
{
    protected static ?string $model = ClientType::class;

    protected static ?string $navigationIcon = 'heroicon-o-tag';

    protected static ?string $navigationGroup = 'Administración';

    protected static ?string $navigationLabel = 'Tipos de Cliente';

    protected static ?string $modelLabel = 'Tipo de Cliente';

    protected static ?string $pluralModelLabel = 'Tipos de Cliente';

    protected static ?int $navigationSort = 4;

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
        if (! static::canAccess() || ! $record instanceof ClientType) {
            return false;
        }

        return ! $record->is_default && ! $record->users()->exists();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['warehouse'])
            ->withCount('users');
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Configuración del Tipo de Cliente')
                    ->description('Asocia cada tipo de cliente con la bodega física en EE. UU. donde debe enviar sus compras.')
                    ->icon('heroicon-o-tag')
                    ->schema([
                        Forms\Components\Grid::make(3)
                            ->schema([
                                Forms\Components\TextInput::make('code')
                                    ->label('Código Interno')
                                    ->required()
                                    ->maxLength(30)
                                    ->unique(ignoreRecord: true)
                                    ->prefixIcon('heroicon-o-hashtag')
                                    ->placeholder('Ej: estandar, corporativo')
                                    ->extraInputAttributes(['style' => 'text-transform: lowercase'])
                                    ->dehydrateStateUsing(static fn (string $state): string => strtolower(trim($state))),

                                Forms\Components\TextInput::make('name')
                                    ->label('Nombre Visible')
                                    ->required()
                                    ->maxLength(80)
                                    ->prefixIcon('heroicon-o-tag')
                                    ->placeholder('Ej: Estándar, Corporativo / VIP'),

                                Forms\Components\Select::make('warehouse_id')
                                    ->label('Bodega Asignada en EE. UU.')
                                    ->required()
                                    ->native(false)
                                    ->searchable()
                                    ->prefixIcon('heroicon-o-building-storefront')
                                    ->options(static fn (): array => Warehouse::query()
                                        ->active()
                                        ->orderByDesc('is_default')
                                        ->orderBy('code')
                                        ->get()
                                        ->mapWithKeys(static fn (Warehouse $warehouse): array => [
                                            $warehouse->getKey() => "{$warehouse->code} · {$warehouse->name} ({$warehouse->city}, {$warehouse->state})",
                                        ])
                                        ->all())
                                    ->helperText('Todos los clientes con este tipo recibirán esta dirección en su casillero.'),
                            ]),

                        Forms\Components\TextInput::make('description')
                            ->label('Descripción')
                            ->maxLength(255)
                            ->placeholder('Ej: Tarifa y bodega estándar para compras personales'),

                        Forms\Components\Grid::make(2)
                            ->schema([
                                Forms\Components\Toggle::make('is_default')
                                    ->label('Tipo por Defecto al Registrarse')
                                    ->inline(false)
                                    ->helperText('Se asigna automáticamente a nuevos clientes registrados desde /portal.'),

                                Forms\Components\Toggle::make('is_active')
                                    ->label('Tipo Activo')
                                    ->default(true)
                                    ->inline(false),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('is_default', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Tipo de Cliente')
                    ->description(static fn (ClientType $record): string => $record->code)
                    ->searchable(['name', 'code'])
                    ->sortable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('warehouse.code')
                    ->label('Bodega Asignada')
                    ->badge()
                    ->color('blue')
                    ->placeholder('Sin bodega')
                    ->description(static function (ClientType $record): ?string {
                        if ($record->warehouse === null) {
                            return null;
                        }

                        return "{$record->warehouse->name} · {$record->warehouse->street}, {$record->warehouse->city}";
                    }),

                Tables\Columns\TextColumn::make('users_count')
                    ->label('Clientes')
                    ->suffix(' clientes')
                    ->alignCenter()
                    ->sortable(),

                Tables\Columns\IconColumn::make('is_default')
                    ->label('Por Defecto')
                    ->boolean()
                    ->alignCenter()
                    ->sortable(),

                Tables\Columns\IconColumn::make('is_active')
                    ->label('Activo')
                    ->boolean()
                    ->alignCenter()
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('warehouse_id')
                    ->label('Bodega')
                    ->relationship('warehouse', 'name'),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->icon('heroicon-o-pencil-square')
                    ->iconButton()
                    ->tooltip('Editar tipo de cliente'),
            ])
            ->bulkActions([]);
    }

    /**
     * @return array<string, \Filament\Resources\Pages\PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListClientTypes::route('/'),
            'create' => Pages\CreateClientType::route('/create'),
            'edit' => Pages\EditClientType::route('/{record}/edit'),
        ];
    }
}
