<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ExpiredPageController
{
    public function __invoke(Request $request): Response
    {
        $panel = $request->query('panel');

        return response()->view('errors.419', [
            'panel' => in_array($panel, ['admin', 'portal'], true) ? $panel : 'portal',
        ], 419);
    }
}
