<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Actions\RegisterBusiness;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\SignInCode;
use App\Modules\Identity\Notifications\VerifyEmailCode;
use App\Modules\Identity\Support\MePresenter;
use App\Modules\Identity\Support\OneTimeCodes;
use App\Modules\Identity\Support\SessionRegistry;
use App\Modules\Identity\Support\SignIn;
use App\Modules\Identity\Support\TwoFactor;
use App\Modules\Tenancy\Http\Middleware\ResolveTenant;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\Tenancy;
use App\Support\Audit\Audit;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

/**
 * Sign-up, sign-in (password, email code, two-factor), sign-out and password reset.
 * Answers never reveal whether an email has an account, except sign-up (unavoidable).
 */
final class AuthController
{
    public function __construct(
        private readonly SignIn $signIn,
        private readonly OneTimeCodes $codes,
        private readonly TwoFactor $twoFactor,
        private readonly SessionRegistry $sessions,
        private readonly MePresenter $me,
    ) {}

    public function providers(): JsonResponse
    {
        $google = filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));

        return new JsonResponse([
            'registration' => (bool) config('identity.registration_enabled'),
            'google' => [
                'status' => $google ? 'connected' : 'awaiting_configuration',
                'label' => $google ? 'Sign in with Google' : 'Awaiting configuration',
            ],
        ]);
    }

    public function register(Request $request, RegisterBusiness $register): JsonResponse
    {
        if (! config('identity.registration_enabled')) {
            throw new ProblemException(403, 'auth.registration_closed', 'Sign-up is closed.', 'Ask an Owner or Admin of your business to invite you.');
        }

        /** @var array{name: string, email: string, password: string, company_name: string, phone?: string|null} $data */
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'company_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:191', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ], [
            'email.unique' => 'An account with this email already exists. Sign in instead.',
        ]);

        $user = $register->handle($data);
        $this->sendVerificationCode($user);
        $this->signIn->complete($request, $user, 'register');

        return $this->authenticated($request, 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:191'],
            'password' => ['required', 'string', 'max:200'],
        ]);

        $key = SignIn::lockoutKey($data['email']);
        $this->assertNotLocked($key);

        $user = User::query()->where('email', mb_strtolower($data['email']))->first();
        // Hash even when there is no user so response time doesn't reveal which emails exist.
        $valid = Hash::check($data['password'], $user->password ?? '$2y$12$'.str_repeat('a', 53));

        if (! $user instanceof User || $user->password === null || ! $valid) {
            RateLimiter::hit($key, (int) config('identity.lockout.minutes') * 60);
            Audit::record('auth.login_failed', $user, ['method' => 'password'], $user);

            throw new ProblemException(422, 'auth.invalid_credentials', 'That email and password don’t match.', null, [
                'email' => ['That email and password don’t match.'],
            ]);
        }

        return $this->respond($request, $this->signIn->attempt($request, $user, 'password'));
    }

    public function twoFactorChallenge(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required_without:recovery_code', 'nullable', 'string', 'max:10'],
            'recovery_code' => ['required_without:code', 'nullable', 'string', 'max:20'],
        ]);

        $user = $this->signIn->pendingUser($request);
        $key = 'two-factor-failures:'.$user->getKey();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $request->session()->forget(SignIn::PENDING_KEY);
            throw new ProblemException(429, 'auth.locked', 'Too many wrong codes.', 'Sign in again in a few minutes.', null, ['Retry-After' => (string) RateLimiter::availableIn($key)]);
        }

        $secret = (string) $user->two_factor_secret;
        $ok = filled($data['code'] ?? null)
            ? $this->twoFactor->verify($user, $secret, (string) $data['code'])
            : $this->twoFactor->useRecoveryCode($user, (string) $data['recovery_code']);

        if (! $ok) {
            RateLimiter::hit($key, 600);
            Audit::record('auth.two_factor_failed', $user, [], $user);
            $field = filled($data['code'] ?? null) ? 'code' : 'recovery_code';

            throw new ProblemException(422, 'auth.invalid_code', 'That code isn’t valid.', null, [$field => ['That code isn’t valid. Check your authenticator app and try again.']]);
        }

        RateLimiter::clear($key);
        if (blank($data['code'] ?? null)) {
            Audit::record('auth.recovery_code_used', $user, ['remaining' => count($user->two_factor_recovery_codes ?? [])], $user);
        }
        $this->signIn->complete($request, $user, $this->signIn->pendingMethod($request).'+totp');

        return $this->authenticated($request);
    }

    public function sendLoginCode(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:191']]);
        $user = User::query()->where('email', mb_strtolower($data['email']))->first();

        if ($user instanceof User && $this->codes->maySend('login', $user->email)) {
            $user->notify(new SignInCode($this->codes->issue('login', $user->email)));
        }

        return new JsonResponse(['status' => 'sent'], 202);
    }

    public function verifyLoginCode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:191'],
            'code' => ['required', 'string', 'max:10'],
        ]);

        $key = SignIn::lockoutKey($data['email']);
        $this->assertNotLocked($key);

        $user = User::query()->where('email', mb_strtolower($data['email']))->first();
        if (! $user instanceof User || ! $this->codes->verify('login', $user->email, $data['code'])) {
            RateLimiter::hit($key, (int) config('identity.lockout.minutes') * 60);
            Audit::record('auth.login_failed', $user, ['method' => 'email_code'], $user);

            throw new ProblemException(422, 'auth.invalid_code', 'That code isn’t valid or has expired.', null, ['code' => ['That code isn’t valid or has expired. Ask for a new one.']]);
        }

        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return $this->respond($request, $this->signIn->attempt($request, $user, 'email_code'));
    }

    public function logout(Request $request): Response
    {
        $user = $request->user();
        if ($user instanceof User) {
            Audit::record('auth.logout', $user, [], $user);
        }
        if ($request->hasSession()) {
            $this->sessions->forget($request);
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:191']]);
        // The answer is the same whether or not the account exists. The broker throttles resends.
        Password::broker()->sendResetLink(['email' => mb_strtolower($data['email'])]);

        return new JsonResponse(['status' => 'sent'], 202);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:200'],
            'email' => ['required', 'string', 'email', 'max:191'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::broker()->reset(
            ['email' => mb_strtolower($data['email']), 'token' => $data['token'], 'password' => $data['password']],
            function (User $user, string $password): void {
                $user->forceFill(['password' => $password, 'password_changed_at' => now()])->setRememberToken(Str::random(60));
                $user->save();
                $this->sessions->revokeAll($user);
                $user->tokens()->delete();
                Audit::record('auth.password_reset', $user, [], $user, $user->last_tenant_id);
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw new ProblemException(422, 'auth.reset_invalid', 'This reset link isn’t valid any more.', null, ['token' => ['This reset link has expired or was already used. Ask for a new one.']]);
        }

        RateLimiter::clear(SignIn::lockoutKey($data['email']));

        return new JsonResponse(['status' => 'reset']);
    }

    private function assertNotLocked(string $key): void
    {
        if (RateLimiter::tooManyAttempts($key, (int) config('identity.lockout.attempts'))) {
            $seconds = RateLimiter::availableIn($key);
            throw new ProblemException(429, 'auth.locked', 'Too many failed sign-in attempts.', 'This account is locked for '.max(1, (int) ceil($seconds / 60)).' minutes. You can reset your password instead.', null, ['Retry-After' => (string) $seconds]);
        }
    }

    private function sendVerificationCode(User $user): void
    {
        if ($this->codes->maySend('verify', $user->email)) {
            $user->notify(new VerifyEmailCode($this->codes->issue('verify', $user->email)));
        }
    }

    /** @param  array{status: string}  $result */
    private function respond(Request $request, array $result): JsonResponse
    {
        return $result['status'] === 'authenticated'
            ? $this->authenticated($request)
            : new JsonResponse($result);
    }

    private function authenticated(Request $request, int $status = 200): JsonResponse
    {
        /** @var User $user */
        $user = Auth::guard('web')->user();
        $tenantId = $request->session()->get(ResolveTenant::SESSION_KEY);
        app(Tenancy::class)->set(is_int($tenantId) ? Tenant::query()->with('plan')->find($tenantId) : null);

        return new JsonResponse(['status' => 'authenticated', 'me' => $this->me->present($user)], $status);
    }
}
