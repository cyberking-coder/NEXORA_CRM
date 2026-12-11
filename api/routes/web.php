<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// The API has no web pages of its own. Horizon, Pulse, the API docs and (Phase 2) the Filament
// admin panel register their own routes, each behind an access gate.
Route::get('/', fn () => response()->json([
    'name' => config('app.name').' API',
    'version' => config('app.version'),
    'health' => url('/api/v1/health'),
]));
