<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Models\Admin;
use App\Modules\Identity\Support\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

final class AdminTwoFactorController
{
    public function show(): View|RedirectResponse
    {
        return Admin::current() !== null ? redirect('/admin') : view('admin.two-factor');
    }

    public function verify(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:10']]);
        /** @var Admin $admin */
        $admin = Auth::guard('admin')->user();
        $key = 'admin-2fa:'.$admin->getKey();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            Auth::guard('admin')->logout();
            $request->session()->invalidate();

            return redirect('/admin/login');
        }

        // The TOTP verifier keys replay protection by user id; staff ids are prefixed to stay apart.
        $ok = $twoFactor->verifySecret('admin:'.$admin->getKey(), $admin->two_factor_secret, (string) $request->input('code'));
        if (! $ok) {
            RateLimiter::hit($key, 900);

            return back()->withErrors(['code' => 'That code isn’t valid.']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->put(Admin::TWO_FACTOR_SESSION_KEY, $admin->getKey());
        $admin->forceFill(['last_login_at' => now()])->save();
        activity('admin')->causedBy($admin)->event('admin.login')->withProperties(['ip' => $request->ip()])->log('admin.login');

        return redirect()->intended('/admin');
    }
}
