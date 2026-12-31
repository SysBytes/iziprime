<?php

declare(strict_types=1);

use App\Http\Controllers\ExpiredPageController;
use App\Http\Controllers\PublicSiteController;
use Illuminate\Support\Facades\Route;

// Sitio web público IZIPRIME (sin dependencias de Filament).
Route::get('/', [PublicSiteController::class, 'home'])->name('home');
Route::get('/registro', [PublicSiteController::class, 'register'])->name('site.register');
Route::get('/gracias', [PublicSiteController::class, 'thanks'])->name('site.thanks');
Route::get('/coming-soon', [PublicSiteController::class, 'comingSoon'])->name('site.coming-soon');

// Redirecciones permanentes desde URLs estáticas heredadas.
Route::redirect('/index.html', '/', 301);
Route::redirect('/registro.html', '/registro', 301);
Route::redirect('/gracias.html', '/gracias', 301);

// Página dedicada de sesión/página expirada (419) para redirección limpia desde peticiones Livewire/Filament.
Route::get('/error/419', ExpiredPageController::class)->name('errors.expired');
