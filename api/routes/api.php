<?php

declare(strict_types=1);

use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

/*
| Core routes under /api/v1. Each module mounts its own routes from
| app/Modules/{Name}/routes/api.php (see App\Support\Modules\ModuleServiceProvider).
*/

Route::get('/health', [HealthController::class, 'live'])->name('health.live')->withoutMiddleware('throttle:api');
Route::get('/health/ready', [HealthController::class, 'ready'])->name('health.ready');
