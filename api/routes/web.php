<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\AdminTwoFactorController;
use App\Http\Middleware\Admin\RestrictAdminIp;
use Illuminate\Support\Facades\Route;

// The API has no web pages of its own. Horizon, Pulse, the API docs and the Filament admin
// panel (/admin) register their own routes, each behind an access gate.
Route::get('/', fn () => response()->json([
    'name' => config('app.name').' API',
    'version' => config('app.version'),
    'health' => url('/api/v1/health'),
]));

// Second step of the super-admin sign-in (the panel's own login page is the first).
Route::middleware([RestrictAdminIp::class, 'auth:admin', 'throttle:auth'])->prefix('admin/two-factor')->group(function () {
    Route::get('/', [AdminTwoFactorController::class, 'show'])->name('admin.two-factor');
    Route::post('/', [AdminTwoFactorController::class, 'verify'])->name('admin.two-factor.verify');
});
