<?php

declare(strict_types=1);

namespace App\Filament\Portal\Pages\Auth;

use Filament\Actions\Action;
use Filament\Pages\Auth\Login as BaseLogin;

class Login extends BaseLogin
{
    public function registerAction(): Action
    {
        return Action::make('register')
            ->link()
            ->label('Crea tu casillero')
            ->url(filament()->getRegistrationUrl());
    }
}
