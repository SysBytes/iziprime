<?php

declare(strict_types=1);

namespace App\Filament\Portal\Pages\Auth;

use Filament\Forms\Components\Component;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Pages\Auth\EditProfile as BaseEditProfile;

class EditProfile extends BaseEditProfile
{
    protected static bool $shouldRegisterNavigation = false;

    public function form(Form $form): Form
    {
        return $form
            ->inlineLabel(false)
            ->schema([
                Section::make('Información de tu Cuenta y Casillero')
                    ->description('Tus datos personales y el código único de casillero en EE. UU.')
                    ->icon('heroicon-o-identification')
                    ->schema([
                        Grid::make(3)
                            ->schema([
                                TextInput::make('locker_code')
                                    ->label('Código de Casillero')
                                    ->prefixIcon('heroicon-o-hashtag')
                                    ->disabled()
                                    ->dehydrated(false)
                                    ->helperText('Asignado automáticamente para tus compras en EE. UU.'),

                                $this->getNameFormComponent(),

                                $this->getEmailFormComponent(),
                            ]),
                    ]),

                Section::make('Dirección de Entrega en Colombia')
                    ->description('Aquí despacharemos tus paquetes consolidados e individuales cuando lleguen a Colombia.')
                    ->icon('heroicon-o-map-pin')
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                $this->getPhoneFormComponent(),

                                $this->getCityCoFormComponent(),
                            ]),

                        $this->getAddressCoFormComponent(),
                    ]),

                Section::make('Seguridad')
                    ->description('Deja estos campos vacíos si no deseas cambiar tu contraseña actual.')
                    ->icon('heroicon-o-lock-closed')
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                $this->getPasswordFormComponent(),

                                $this->getPasswordConfirmationFormComponent(),
                            ]),
                    ]),
            ]);
    }

    protected function getPhoneFormComponent(): Component
    {
        return TextInput::make('phone')
            ->label('Teléfono / WhatsApp')
            ->tel()
            ->required()
            ->maxLength(30)
            ->prefixIcon('heroicon-o-phone')
            ->placeholder('Ej: +57 300 123 4567')
            ->helperText('Número de contacto para coordinar la entrega nacional.');
    }

    protected function getCityCoFormComponent(): Component
    {
        return TextInput::make('city_co')
            ->label('Ciudad / Departamento en Colombia')
            ->required()
            ->maxLength(120)
            ->prefixIcon('heroicon-o-building-office-2')
            ->placeholder('Ej: Bogotá D.C., Medellín, Cali')
            ->helperText('Ciudad destino para la transportadora nacional.');
    }

    protected function getAddressCoFormComponent(): Component
    {
        return TextInput::make('address_co')
            ->label('Dirección Completa de Entrega en Colombia')
            ->required()
            ->maxLength(255)
            ->prefixIcon('heroicon-o-map-pin')
            ->placeholder('Ej: Calle 100 # 15-20 Apto 402, Barrio Chicó')
            ->helperText('Incluye calle/carrera, número, torre, apartamento o punto de referencia.');
    }
}
