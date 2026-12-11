<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\SignIn;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/**
 * Sign in with Google for existing accounts. Google does not create accounts: people join by
 * signing up or through an invitation, then can use Google with the same verified email.
 * Without credentials every request goes back to the login page with
 * error=integration.awaiting_configuration (never a pretend success).
 */
final class GoogleController
{
    public function __construct(private readonly SignIn $signIn) {}

    public function redirect(): SymfonyRedirect
    {
        if (! $this->configured()) {
            return $this->toApp('/login', ['error' => 'integration.awaiting_configuration']);
        }

        // The Google provider asks for openid, profile and email by default.
        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        if (! $this->configured()) {
            return $this->toApp('/login', ['error' => 'integration.awaiting_configuration']);
        }

        try {
            /** @var GoogleUser $google */
            $google = Socialite::driver('google')->user();
        } catch (Throwable) {
            return $this->toApp('/login', ['error' => 'auth.google_failed']);
        }

        $verified = (bool) ($google->user['email_verified'] ?? false);
        $email = mb_strtolower((string) $google->getEmail());

        $user = User::query()->where('google_id', $google->getId())->first();
        if (! $user instanceof User && $verified && $email !== '') {
            $user = User::query()->where('email', $email)->first();
            $user?->forceFill(['google_id' => $google->getId(), 'email_verified_at' => $user->email_verified_at ?? now()])->save();
            if ($user instanceof User) {
                Audit::record('auth.google_linked', $user, [], $user, $user->last_tenant_id);
            }
        }

        if (! $user instanceof User) {
            return $this->toApp('/login', ['error' => 'auth.no_account']);
        }

        $result = $this->signIn->attempt($request, $user, 'google');

        return $result['status'] === 'two_factor_required'
            ? $this->toApp('/login/two-factor')
            : $this->toApp('/');
    }

    private function configured(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    /** @param  array<string, string>  $query */
    private function toApp(string $path, array $query = []): RedirectResponse
    {
        $url = config('identity.frontend_url').$path.($query === [] ? '' : '?'.http_build_query($query));

        return new RedirectResponse($url);
    }
}
