<?php

declare(strict_types=1);

use App\Modules\Identity\Http\Controllers\AccountController;
use App\Modules\Identity\Http\Controllers\ApiTokenController;
use App\Modules\Identity\Http\Controllers\AuditController;
use App\Modules\Identity\Http\Controllers\AuthController;
use App\Modules\Identity\Http\Controllers\InvitationController;
use App\Modules\Identity\Http\Controllers\MemberController;
use App\Modules\Identity\Http\Controllers\RoleController;
use Illuminate\Support\Facades\Route;

/*
| Identity routes under /api/v1.
|
| Middleware groups (bootstrap/app.php):
|   account     signed in (session or token), business optional, 2FA enrolment not enforced
|   tenant.app  signed in, business resolved, Owner/Admin 2FA enforced, idempotency keys
*/

// ── Public, rate limited per IP ─────────────────────────────────────────────────────────
Route::middleware('throttle:auth')->group(function () {
    Route::get('auth/providers', [AuthController::class, 'providers'])->name('auth.providers');
    Route::post('auth/register', [AuthController::class, 'register'])->name('auth.register');
    Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');
    Route::post('auth/two-factor-challenge', [AuthController::class, 'twoFactorChallenge'])->name('auth.two-factor');
    Route::post('auth/login-code', [AuthController::class, 'sendLoginCode'])->name('auth.login-code');
    Route::post('auth/login-code/verify', [AuthController::class, 'verifyLoginCode'])->name('auth.login-code.verify');
    Route::post('auth/forgot-password', [AuthController::class, 'forgotPassword'])->name('auth.forgot-password');
    Route::post('auth/reset-password', [AuthController::class, 'resetPassword'])->name('auth.reset-password');
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

    Route::get('invitations/preview', [InvitationController::class, 'preview'])->name('invitations.preview');
    Route::post('invitations/accept', [InvitationController::class, 'accept'])->name('invitations.accept');
});

// ── The signed-in person's own account ─────────────────────────────────────────────────
Route::middleware('account')->group(function () {
    Route::get('me', [AccountController::class, 'show'])->name('me.show');
    Route::patch('me', [AccountController::class, 'update'])->name('me.update');

    Route::middleware('session.only')->group(function () {
        Route::post('me/switch-tenant', [AccountController::class, 'switchTenant'])->name('me.switch-tenant');
        Route::put('me/password', [AccountController::class, 'changePassword'])->name('me.password');
        Route::post('me/email/verification-code', [AccountController::class, 'sendVerification'])->name('me.email.send');
        Route::post('me/email/verify', [AccountController::class, 'verifyEmail'])->name('me.email.verify');

        Route::post('me/two-factor', [AccountController::class, 'enableTwoFactor'])->name('me.two-factor.enable');
        Route::post('me/two-factor/confirm', [AccountController::class, 'confirmTwoFactor'])->name('me.two-factor.confirm');
        Route::post('me/two-factor/recovery-codes', [AccountController::class, 'regenerateRecoveryCodes'])->name('me.two-factor.recovery');
        Route::delete('me/two-factor', [AccountController::class, 'disableTwoFactor'])->name('me.two-factor.disable');

        Route::get('me/sessions', [AccountController::class, 'sessions'])->name('me.sessions');
        Route::delete('me/sessions', [AccountController::class, 'revokeOtherSessions'])->name('me.sessions.revoke-others');
        Route::delete('me/sessions/{session}', [AccountController::class, 'revokeSession'])->name('me.sessions.revoke')->where('session', '[0-9a-f]{64}');
    });
});

// ── Inside a business ──────────────────────────────────────────────────────────────────
Route::middleware('tenant.app')->group(function () {
    Route::get('roles', [RoleController::class, 'index'])->middleware('allowed:users.view')->name('roles.index');
    Route::get('permissions', [RoleController::class, 'permissions'])->middleware('allowed:users.view')->name('permissions.index');

    Route::get('users', [MemberController::class, 'index'])->middleware('allowed:users.view')->name('users.index');
    Route::patch('users/{member}', [MemberController::class, 'update'])->middleware('allowed:users.manage')->name('users.update');
    Route::delete('users/{member}', [MemberController::class, 'destroy'])->middleware('allowed:users.manage')->name('users.destroy');

    Route::middleware('allowed:users.manage')->group(function () {
        Route::get('invitations', [InvitationController::class, 'index'])->name('invitations.index');
        Route::post('invitations', [InvitationController::class, 'store'])->name('invitations.store');
        Route::post('invitations/{invitation}/resend', [InvitationController::class, 'resend'])->name('invitations.resend');
        Route::delete('invitations/{invitation}', [InvitationController::class, 'destroy'])->name('invitations.destroy');
    });

    Route::middleware(['session.only', 'allowed:api_tokens.manage'])->group(function () {
        Route::get('api-tokens', [ApiTokenController::class, 'index'])->name('api-tokens.index');
        Route::post('api-tokens', [ApiTokenController::class, 'store'])->name('api-tokens.store');
        Route::delete('api-tokens/{token}', [ApiTokenController::class, 'destroy'])->name('api-tokens.destroy')->whereNumber('token');
    });

    Route::get('audit-events', [AuditController::class, 'index'])->middleware('allowed:audit.view')->name('audit.index');
});
