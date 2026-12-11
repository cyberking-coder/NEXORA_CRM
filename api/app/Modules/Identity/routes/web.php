<?php

declare(strict_types=1);

use App\Modules\Identity\Http\Controllers\GoogleController;
use Illuminate\Support\Facades\Route;

// Sign in with Google: browser redirects, so these live on the web middleware group.
Route::middleware('throttle:auth')->group(function () {
    Route::get('auth/google/redirect', [GoogleController::class, 'redirect'])->name('auth.google.redirect');
    Route::get('auth/google/callback', [GoogleController::class, 'callback'])->name('auth.google.callback');
});
