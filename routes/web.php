<?php

declare(strict_types=1);

use App\Http\Controllers\ExpiredPageController;
use Illuminate\Support\Facades\Route;

// Redirección temporal al portal de clientes mientras se construye el frontend público Blade + Bootstrap 5.
Route::redirect('/', '/portal', 302)->name('home');

// Página dedicada de sesión/página expirada (419) para redirección limpia desde peticiones Livewire/Filament.
Route::get('/error/419', ExpiredPageController::class)->name('errors.expired');
