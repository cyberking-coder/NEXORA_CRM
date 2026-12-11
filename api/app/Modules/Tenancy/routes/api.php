<?php

declare(strict_types=1);

use App\Modules\Tenancy\Http\Controllers\TeamController;
use App\Modules\Tenancy\Http\Controllers\TenantController;
use Illuminate\Support\Facades\Route;

Route::middleware('tenant.app')->group(function () {
    Route::get('tenant', [TenantController::class, 'show'])->middleware('allowed:tenant.view')->name('tenant.show');
    Route::patch('tenant', [TenantController::class, 'update'])->middleware('allowed:tenant.manage')->name('tenant.update');
    Route::get('tenant/usage', [TenantController::class, 'usage'])->middleware('allowed:tenant.view')->name('tenant.usage');

    Route::get('teams', [TeamController::class, 'index'])->middleware('allowed:users.view')->name('teams.index');
    Route::middleware('allowed:teams.manage')->group(function () {
        Route::post('teams', [TeamController::class, 'store'])->name('teams.store');
        Route::patch('teams/{team}', [TeamController::class, 'update'])->name('teams.update');
        Route::delete('teams/{team}', [TeamController::class, 'destroy'])->name('teams.destroy');
    });
});
