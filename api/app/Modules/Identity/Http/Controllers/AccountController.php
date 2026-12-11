<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserSession;
use App\Modules\Identity\Notifications\VerifyEmailCode;
use App\Modules\Identity\Support\MePresenter;
use App\Modules\Identity\Support\OneTimeCodes;
use App\Modules\Identity\Support\Roles;
use App\Modules\Identity\Support\SessionRegistry;
use App\Modules\Identity\Support\TwoFactor;
use App\Modules\Tenancy\Http\Middleware\ResolveTenant;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\Tenancy;
use App\Support\Audit\Audit;
use App\Support\Http\ProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

/** The signed-in person's own account: profile, password, email, two-factor, sessions, business switch. */
final class AccountController
{
    public function __construct(
        private readonly MePresenter $me,
        private readonly SessionRegistry $sessions,
        private readonly TwoFactor $twoFactor,
        private readonly OneTimeCodes $codes,
        private readonly Roles $roles,
    ) {}

    public function show(Request $request): JsonResponse
    {
        return new JsonResponse($this->me->present($this->user($request)));
    }

    public function update(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
        ]);
        $user->fill($data)->save();

        return new JsonResponse($this->me->present($user));
    }

    public function changePassword(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'current_password' => [$user->password === null ? 'nullable' : 'required', 'string', 'max:200'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        if ($user->password !== null && ! Hash::check((string) $data['current_password'], $user->password)) {
            throw new ProblemException(422, 'validation.failed', 'Your current password isn’t right.', null, ['current_password' => ['Your current password isn’t right.']]);
        }

        $user->forceFill(['password' => $data['password'], 'password_changed_at' => now()])->setRememberToken(Str::random(60));
        $user->save();

        // Every other browser and every API token stops working (D-034).
        $ended = $this->sessions->revokeAll($user, $request->session()->getId());
        $tokens = $user->tokens()->delete();
        Audit::record('auth.password_changed', $user, ['sessions_ended' => $ended, 'tokens_revoked' => $tokens]);

        return new JsonResponse(['status' => 'changed', 'sessions_ended' => $ended, 'tokens_revoked' => $tokens]);
    }

    public function sendVerification(Request $request): JsonResponse
    {
        $user = $this->user($request);
        if ($user->email_verified_at !== null) {
            return new JsonResponse(['status' => 'verified']);
        }
        if ($this->codes->maySend('verify', $user->email)) {
            $user->notify(new VerifyEmailCode($this->codes->issue('verify', $user->email)));
        }

        return new JsonResponse(['status' => 'sent'], 202);
    }

    public function verifyEmail(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:10']]);
        if ($user->email_verified_at === null) {
            if (! $this->codes->verify('verify', $user->email, $data['code'])) {
                throw new ProblemException(422, 'auth.invalid_code', 'That code isn’t valid or has expired.', null, ['code' => ['That code isn’t valid or has expired. Ask for a new one.']]);
            }
            $user->forceFill(['email_verified_at' => now()])->save();
            Audit::record('auth.email_verified', $user);
        }

        return new JsonResponse($this->me->present($user));
    }

    /** Step 1 of turning on two-factor: a new secret and QR code. Not active until confirmed. */
    public function enableTwoFactor(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $this->confirmIdentity($request, $user);
        if ($user->hasTwoFactor()) {
            throw new ProblemException(409, 'auth.two_factor_enabled', 'Two-factor authentication is already on.');
        }

        $secret = $this->twoFactor->newSecret();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null])->save();
        $url = $this->twoFactor->otpauthUrl($user, $secret);

        return new JsonResponse(['secret' => $secret, 'otpauth_url' => $url, 'qr_svg' => $this->twoFactor->qrSvg($url)]);
    }

    /** Step 2: proves the authenticator app works; returns recovery codes once. */
    public function confirmTwoFactor(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:10']]);
        if ($user->hasTwoFactor()) {
            throw new ProblemException(409, 'auth.two_factor_enabled', 'Two-factor authentication is already on.');
        }
        if ($user->two_factor_secret === null || ! $this->twoFactor->verify($user, $user->two_factor_secret, $data['code'])) {
            throw new ProblemException(422, 'auth.invalid_code', 'That code isn’t valid.', null, ['code' => ['That code isn’t valid. Check the time on your phone and try the newest code.']]);
        }

        $codes = $this->twoFactor->newRecoveryCodes();
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => $codes])->save();
        Audit::record('auth.two_factor_enabled', $user);

        return new JsonResponse(['recovery_codes' => $codes]);
    }

    public function regenerateRecoveryCodes(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $this->confirmIdentity($request, $user);
        if (! $user->hasTwoFactor()) {
            throw new ProblemException(409, 'auth.two_factor_disabled', 'Two-factor authentication is off.');
        }
        $codes = $this->twoFactor->newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $codes])->save();
        Audit::record('auth.recovery_codes_regenerated', $user);

        return new JsonResponse(['recovery_codes' => $codes]);
    }

    public function disableTwoFactor(Request $request): Response
    {
        $user = $this->user($request);
        $this->confirmIdentity($request, $user);

        $requiredBy = $user->memberships()->where('status', Membership::STATUS_ACTIVE)->pluck('tenant_id')
            ->contains(fn ($tenantId) => $this->roles->requiresTwoFactor($this->roles->roleIn($user, (int) $tenantId)));
        if ($requiredBy) {
            throw new ProblemException(409, 'auth.two_factor_required', 'Your role requires two-factor authentication.', 'Owners and Admins can’t turn it off. You can set it up again on a new device instead.');
        }

        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null])->save();
        Audit::record('auth.two_factor_disabled', $user);

        return response()->noContent();
    }

    public function sessions(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $rows = UserSession::query()->where('user_id', $user->getKey())->orderByDesc('last_active_at')->get();

        return new JsonResponse(['data' => $rows->map(fn (UserSession $s) => [
            'id' => $s->id,
            'ip_address' => $s->ip_address,
            'user_agent' => $s->user_agent,
            'signed_in_at' => $s->authenticated_at->toIso8601String(),
            'last_active_at' => $s->last_active_at->toIso8601String(),
            'current' => $this->sessions->isCurrent($s, $request),
        ])->values()]);
    }

    public function revokeSession(Request $request, string $session): Response
    {
        $user = $this->user($request);
        $row = UserSession::query()->where('user_id', $user->getKey())->find($session);
        if (! $row instanceof UserSession) {
            throw new ProblemException(404, 'resource.not_found', 'Not found.');
        }
        if ($this->sessions->isCurrent($row, $request)) {
            throw new ProblemException(409, 'auth.current_session', 'That’s this browser.', 'Use Sign out to end this session.');
        }
        $this->sessions->revoke($row);
        Audit::record('auth.session_revoked', $user);

        return response()->noContent();
    }

    public function revokeOtherSessions(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $ended = $this->sessions->revokeAll($user, $request->session()->getId());
        Audit::record('auth.sessions_revoked', $user, ['count' => $ended]);

        return new JsonResponse(['sessions_ended' => $ended]);
    }

    public function switchTenant(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate(['tenant' => ['required', 'string', 'size:26']]);

        $tenant = Tenant::query()->with('plan')->where('ulid', $data['tenant'])->first();
        $member = $tenant !== null && $user->memberships()->where('tenant_id', $tenant->id)->where('status', Membership::STATUS_ACTIVE)->exists();
        if (! $tenant instanceof Tenant || ! $member) {
            // Same answer for a business that doesn't exist and one you aren't in.
            throw new ProblemException(404, 'resource.not_found', 'Not found.');
        }
        if (! $tenant->isUsable()) {
            throw new ProblemException(403, $tenant->status === Tenant::STATUS_SUSPENDED ? 'tenant.suspended' : 'tenant.cancelled', 'This business account is '.$tenant->status.'.');
        }

        $old = $request->session()->getId();
        $request->session()->migrate(true);
        $request->session()->put(ResolveTenant::SESSION_KEY, $tenant->id);
        $this->sessions->rotate($request, $old, $user, $tenant->id);
        $user->forceFill(['last_tenant_id' => $tenant->id])->save();

        app(Tenancy::class)->set($tenant);
        Audit::record('auth.tenant_switched', $tenant);

        return new JsonResponse($this->me->present($user));
    }

    /** Sensitive changes need the password again, or (no password) a sign-in in the last 15 minutes. */
    private function confirmIdentity(Request $request, User $user): void
    {
        if ($user->password !== null) {
            $password = $request->input('password');
            if (! is_string($password) || ! Hash::check($password, $user->password)) {
                throw new ProblemException(422, 'auth.password_confirmation', 'Enter your password to continue.', null, ['password' => ['Your password isn’t right.']]);
            }

            return;
        }

        $started = $request->session()->get(SessionRegistry::STARTED_KEY);
        if (! is_int($started) || CarbonImmutable::createFromTimestamp($started)->addMinutes(15)->isPast()) {
            throw new ProblemException(403, 'auth.reauthentication_required', 'Sign in again to continue.', 'For your security, sign out and back in, then try again.');
        }
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
