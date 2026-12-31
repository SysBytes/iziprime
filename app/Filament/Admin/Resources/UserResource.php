<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Enums\UserRole;
use App\Filament\Admin\Resources\UserResource\Pages;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Password;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationGroup = 'Administración';

    protected static ?string $navigationLabel = 'Usuarios';

    protected static ?string $modelLabel = 'Usuario';

    protected static ?string $pluralModelLabel = 'Usuarios';

    protected static ?int $navigationSort = 1;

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

    public static function canView(Model $record): bool
    {
        if (! static::canAccess() || ! $record instanceof User || $record->isCliente()) {
            return false;
        }

        if ($record->isDeveloper()) {
            $authUser = auth()->user();

            return $authUser instanceof User && $authUser->isDeveloper();
        }

        return true;
    }

    public static function canEdit(Model $record): bool
    {
        if (! static::canAccess() || ! $record instanceof User || $record->isCliente()) {
            return false;
        }

        if ($record->isDeveloper()) {
            $authUser = auth()->user();

            return $authUser instanceof User && $authUser->isDeveloper();
        }

        return true;
    }

    public static function canDelete(Model $record): bool
    {
        return static::canAccess()
            && $record instanceof User
            && ! $record->isCliente()
            && ! $record->isDeveloper()
            && (int) $record->getKey() !== (int) auth()->id();
    }

    public static function getEloquentQuery(): Builder
    {
        $authUser = auth()->user();

        if ($authUser instanceof User && $authUser->isDeveloper()) {
            return parent::getEloquentQuery()->staffIncludingDeveloper();
        }

        return parent::getEloquentQuery()->staff();
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        $authUser = auth()->user();

        if ($authUser instanceof User && $authUser->isDeveloper()) {
            return parent::getGlobalSearchEloquentQuery()->staffIncludingDeveloper();
        }

        return parent::getGlobalSearchEloquentQuery()->staff();
    }

    /**
     * @return list<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return [
            'name',
            'email',
        ];
    }

    /**
     * @param  User  $record
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return [
            'Correo' => $record->email,
            'Rol' => $record->role?->label() ?? '—',
        ];
    }

    public static function form(Form $form): Form
    {
        $staffRoleOptions = [
            UserRole::Admin->value => UserRole::Admin->label(),
            UserRole::Bodega->value => UserRole::Bodega->label(),
        ];

        return $form
            ->schema([
                Forms\Components\Section::make('Usuario Interno del Sistema')
                    ->description('Gestiona administradores y operadores de bodega con acceso a /backoffice.')
                    ->icon('heroicon-o-user-circle')
                    ->schema([
                        Forms\Components\Grid::make(3)
                            ->schema([
                                Forms\Components\TextInput::make('name')
                                    ->label('Nombre Completo')
                                    ->required()
                                    ->maxLength(255)
                                    ->prefixIcon('heroicon-o-user')
                                    ->placeholder('Ej: Laura Gómez'),

                                Forms\Components\TextInput::make('email')
                                    ->label('Correo Electrónico')
                                    ->email()
                                    ->required()
                                    ->maxLength(255)
                                    ->unique(ignoreRecord: true)
                                    ->prefixIcon('heroicon-o-envelope')
                                    ->placeholder('operador@iziprime.co'),

                                Forms\Components\Select::make('role')
                                    ->label('Rol Operativo')
                                    ->options(static fn (?User $record): array => $record?->isDeveloper()
                                        ? [UserRole::Developer->value => UserRole::Developer->label()]
                                        : $staffRoleOptions)
                                    ->default(UserRole::Bodega->value)
                                    ->required()
                                    ->disabled(static fn (?User $record): bool => $record?->isDeveloper() ?? false)
                                    ->dehydrated(static fn (?User $record): bool => ! ($record?->isDeveloper() ?? false))
                                    ->native(false)
                                    ->prefixIcon('heroicon-o-shield-check')
                                    ->helperText('Los clientes con casillero se administran en Administración → Clientes.'),
                            ]),

                        Forms\Components\Grid::make(3)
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
                                    ->helperText('En edición, déjala vacía para conservar la contraseña actual.'),

                                Forms\Components\TextInput::make('password_confirmation')
                                    ->label('Confirmar Contraseña')
                                    ->password()
                                    ->revealable()
                                    ->autocomplete('new-password')
                                    ->required(static fn (string $operation, Get $get): bool => $operation === 'create' || filled($get('password')))
                                    ->same('password')
                                    ->dehydrated(false)
                                    ->prefixIcon('heroicon-o-lock-closed'),

                                Forms\Components\Toggle::make('is_active')
                                    ->label('Usuario Activo')
                                    ->default(true)
                                    ->inline(false)
                                    ->helperText('Desactívalo para revocar su acceso al panel administrativo.'),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        $staffRoleOptions = [
            UserRole::Admin->value => UserRole::Admin->label(),
            UserRole::Bodega->value => UserRole::Bodega->label(),
        ];

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Usuario')
                    ->description(static fn (User $record): string => $record->email)
                    ->searchable(['name', 'email'])
                    ->sortable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('role')
                    ->label('Rol')
                    ->badge()
                    ->formatStateUsing(static fn (UserRole|string|null $state): string => $state instanceof UserRole
                        ? $state->label()
                        : (UserRole::tryFrom((string) $state)?->label() ?? (string) $state))
                    ->color(static function (UserRole|string|null $state): string {
                        $resolved = $state instanceof UserRole ? $state : UserRole::tryFrom((string) $state);

                        return match ($resolved) {
                            UserRole::Developer => 'indigo',
                            UserRole::Admin => 'danger',
                            UserRole::Bodega => 'warning',
                            default => 'gray',
                        };
                    })
                    ->sortable(),

                Tables\Columns\IconColumn::make('is_active')
                    ->label('Activo')
                    ->boolean()
                    ->alignCenter()
                    ->sortable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Registro')
                    ->dateTime('d/m/y H:i')
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('role')
                    ->label('Rol')
                    ->options(static function () use ($staffRoleOptions): array {
                        $authUser = auth()->user();

                        if ($authUser instanceof User && $authUser->isDeveloper()) {
                            return [
                                UserRole::Developer->value => UserRole::Developer->label(),
                                ...$staffRoleOptions,
                            ];
                        }

                        return $staffRoleOptions;
                    }),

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
                    ->tooltip('Editar usuario'),
            ])
            ->bulkActions([]);
    }

    /**
     * @return array<string, \Filament\Resources\Pages\PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
