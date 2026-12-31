<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\OperationalSettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Throwable;

class PublicSiteController extends Controller
{
    public function home(Request $request, OperationalSettingsService $settings): View
    {
        if ($this->shouldShowComingSoon($request, $settings)) {
            return $this->renderComingSoon($settings);
        }

        return view('site.home');
    }

    public function register(Request $request, OperationalSettingsService $settings): View|RedirectResponse
    {
        if ($this->shouldShowComingSoon($request, $settings)) {
            return redirect()->route('home');
        }

        return view('site.register');
    }

    public function thanks(Request $request, OperationalSettingsService $settings): View|RedirectResponse
    {
        if ($this->shouldShowComingSoon($request, $settings)) {
            return redirect()->route('home');
        }

        return view('site.thanks');
    }

    public function comingSoon(Request $request, OperationalSettingsService $settings): View|RedirectResponse
    {
        if (! $settings->comingSoonEnabled() && ! $this->isBackofficeStaff($request)) {
            return redirect()->route('home');
        }

        return $this->renderComingSoon($settings);
    }

    private function shouldShowComingSoon(Request $request, OperationalSettingsService $settings): bool
    {
        if (! $settings->comingSoonEnabled()) {
            return false;
        }

        if ($request->boolean('preview') && $this->isBackofficeStaff($request)) {
            return false;
        }

        return true;
    }

    private function isBackofficeStaff(Request $request): bool
    {
        $user = $request->user();

        return $user instanceof User
            && $user->is_active
            && ($user->isAdmin() || $user->isBodega());
    }

    private function renderComingSoon(OperationalSettingsService $settings): View
    {
        $rawDate = trim($settings->comingSoonLaunchDate());
        $launchAtIso = null;

        if ($rawDate !== '') {
            try {
                $parsed = Carbon::parse($rawDate, (string) config('app.timezone', 'America/Bogota'));
                $launchAtIso = $parsed->toIso8601String();
            } catch (Throwable) {
                $launchAtIso = null;
            }
        }

        return view('site.coming-soon', [
            'launchAtIso' => $launchAtIso,
        ]);
    }
}
