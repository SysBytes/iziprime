<?php

declare(strict_types=1);

namespace App\Filament\Portal\Pages\Auth;

use Filament\Forms\Components\Component;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Pages\Auth\Register as BaseRegister;

class Register extends BaseRegister
{
    protected static bool $shouldRegisterNavigation = false;

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                $this->getNameFormComponent(),
                $this->getEmailFormComponent(),
                $this->getPhoneFormComponent(),
                $this->getCityCoFormComponent(),
                $this->getAddressCoFormComponent(),
                $this->getPasswordFormComponent(),
                $this->getPasswordConfirmationFormComponent(),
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
            ->helperText('Para notificaciones y coordinación de entregas en Colombia.');
    }

    protected function getCityCoFormComponent(): Component
    {
        return TextInput::make('city_co')
            ->label('Ciudad en Colombia')
            ->required()
            ->maxLength(120)
            ->prefixIcon('heroicon-o-building-office-2')
            ->placeholder('Ej: Bogotá D.C., Medellín, Cali')
            ->helperText('Ciudad donde recibirás tus envíos.');
    }

    protected function getAddressCoFormComponent(): Component
    {
        return TextInput::make('address_co')
            ->label('Dirección de Entrega en Colombia')
            ->required()
            ->maxLength(255)
            ->prefixIcon('heroicon-o-map-pin')
            ->placeholder('Ej: Calle 100 # 15-20 Apto 402')
            ->helperText('Dirección completa con apartamento, oficina o barrio.');
    }
}
