<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\ResetPasswordLink;
use App\Modules\Identity\Notifications\SignInCode;
use App\Modules\Identity\Notifications\VerifyEmailCode;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Facades\Socialite;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Notification::fake();
});

describe('sign-up', function () {
    it('creates a business on the trial plan with the person as Owner and signs them in', function () {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Asha Rao',
            'company_name' => 'Rao Exports',
            'email' => 'Asha@Example.in',
            'password' => 'a-long-enough-pass',
            'password_confirmation' => 'a-long-enough-pass',
        ]);

        $response->assertCreated()
            ->assertJsonPath('status', 'authenticated')
            ->assertJsonPath('me.user.email', 'asha@example.in')
            ->assertJsonPath('me.tenant.name', 'Rao Exports')
            ->assertJsonPath('me.tenant.status', 'trial')
            ->assertJsonPath('me.membership.role', 'Owner')
            ->assertJsonPath('me.two_factor_required', true);

        $user = User::query()->where('email', 'asha@example.in')->firstOrFail();
        Notification::assertSentTo($user, VerifyEmailCode::class);
        expect(Tenant::query()->where('name', 'Rao Exports')->first()?->trial_ends_at?->isFuture())->toBeTrue();
        // The Owner must turn on two-factor before using the app.
        assertProblem($this->getJson('/api/v1/tenant'), 403, 'auth.two_factor_required');
        $this->getJson('/api/v1/me')->assertOk();
    });

    it('rejects a duplicate email and a short password', function () {
        User::factory()->create(['email' => 'taken@example.in']);

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'X', 'company_name' => 'Y', 'email' => 'taken@example.in',
            'password' => 'short', 'password_confirmation' => 'short',
        ]);

        assertProblem($response, 422, 'validation.failed');
        expect($response->json('errors'))->toHaveKeys(['email', 'password']);
    });

    it('is refused when sign-up is closed', function () {
        config(['identity.registration_enabled' => false]);

        assertProblem($this->postJson('/api/v1/auth/register', []), 403, 'auth.registration_closed');
    });
});

describe('password sign-in', function () {
    it('signs in, records the session and the audit event', function () {
        $tenant = $this->makeTenant();
        $user = $this->makeMember($tenant, 'Sales rep');

        $this->postJson('/api/v1/auth/login', ['email' => strtoupper($user->email), 'password' => 'correct-horse-battery'])
            ->assertOk()
            ->assertJsonPath('status', 'authenticated')
            ->assertJsonPath('me.tenant.id', $tenant->ulid)
            ->assertJsonPath('me.membership.role', 'Sales rep');

        $this->getJson('/api/v1/me/sessions')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.current', true);
        expect(Activity::query()->where('event', 'auth.login')->where('tenant_id', $tenant->id)->exists())->toBeTrue();
    });

    it('gives the same answer for a wrong password and an unknown email', function () {
        $user = User::factory()->create();

        $wrong = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'not-the-password']);
        $unknown = $this->postJson('/api/v1/auth/login', ['email' => 'nobody@example.in', 'password' => 'not-the-password']);

        assertProblem($wrong, 422, 'auth.invalid_credentials');
        assertProblem($unknown, 422, 'auth.invalid_credentials');
        expect($wrong->json('errors'))->toBe($unknown->json('errors'));
        $this->getJson('/api/v1/me')->assertUnauthorized();
    });

    it('locks the account for 15 minutes after 10 failures, even with the right password', function () {
        $user = User::factory()->create();

        foreach (range(1, 10) as $i) {
            $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong-'.$i]);
        }

        $locked = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'correct-horse-battery']);
        assertProblem($locked, 429, 'auth.locked');
        expect((int) $locked->headers->get('Retry-After'))->toBeGreaterThan(800);

        $this->travel(16)->minutes();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'correct-horse-battery'])->assertOk();
    });

    it('starts a new session id at sign-in (no session fixation)', function () {
        $user = User::factory()->create();
        $this->getJson('/api/v1/auth/providers');
        $before = $this->cookieJar[config('session.cookie')] ?? null;

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'correct-horse-battery'])->assertOk();

        expect($this->cookieJar[config('session.cookie')])->not->toBe($before);
    });

    it('signs out and ends the session', function () {
        $tenant = $this->makeTenant();
        $user = $this->makeMember($tenant);
        $this->signIn($user);

        $this->postJson('/api/v1/auth/logout')->assertNoContent();

        assertProblem($this->getJson('/api/v1/me'), 401, 'auth.unauthenticated');
    });
});

describe('two-factor sign-in', function () {
    it('asks for a code, accepts it once and refuses a replay', function () {
        $tenant = $this->makeTenant();
        $owner = $this->makeMember($tenant, 'Owner');

        $this->postJson('/api/v1/auth/login', ['email' => $owner->email, 'password' => 'correct-horse-battery'])
            ->assertOk()->assertExactJson(['status' => 'two_factor_required']);
        assertProblem($this->getJson('/api/v1/me'), 401, 'auth.unauthenticated');

        $code = $this->totp($owner);
        $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $code])->assertOk()->assertJsonPath('status', 'authenticated');

        // Same code, second browser: refused.
        $this->newBrowser()->postJson('/api/v1/auth/login', ['email' => $owner->email, 'password' => 'correct-horse-battery'])->assertOk();
        assertProblem($this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $code]), 422, 'auth.invalid_code');
    });

    it('accepts a recovery code exactly once', function () {
        $tenant = $this->makeTenant();
        $owner = $this->makeMember($tenant, 'Owner');

        $this->postJson('/api/v1/auth/login', ['email' => $owner->email, 'password' => 'correct-horse-battery']);
        $this->postJson('/api/v1/auth/two-factor-challenge', ['recovery_code' => 'AAAAA-bbbbb'])->assertOk();

        $this->newBrowser()->postJson('/api/v1/auth/login', ['email' => $owner->email, 'password' => 'correct-horse-battery']);
        assertProblem($this->postJson('/api/v1/auth/two-factor-challenge', ['recovery_code' => 'aaaaa-bbbbb']), 422, 'auth.invalid_code');
        expect($owner->refresh()->two_factor_recovery_codes)->toBe(['ccccc-ddddd']);
    });

    it('gives up after 5 wrong codes', function () {
        $owner = $this->makeMember($this->makeTenant(), 'Owner');
        $this->postJson('/api/v1/auth/login', ['email' => $owner->email, 'password' => 'correct-horse-battery']);

        foreach (range(1, 5) as $i) {
            $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => '000000']);
        }

        assertProblem($this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $this->totp($owner)]), 429, 'auth.locked');
        assertProblem($this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $this->totp($owner)]), 401, 'auth.two_factor_expired');
    });

    it('expires the pending sign-in after 5 minutes', function () {
        $owner = $this->makeMember($this->makeTenant(), 'Owner');
        $this->postJson('/api/v1/auth/login', ['email' => $owner->email, 'password' => 'correct-horse-battery']);

        $this->travel(6)->minutes();

        assertProblem($this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $this->totp($owner)]), 401, 'auth.two_factor_expired');
    });
});

describe('email code sign-in', function () {
    it('emails a code and signs in with it once', function () {
        $user = $this->makeMember($this->makeTenant());
        $code = null;

        $this->postJson('/api/v1/auth/login-code', ['email' => $user->email])->assertStatus(202);
        Notification::assertSentTo($user, SignInCode::class, function (SignInCode $n) use (&$code, $user) {
            $code = $n->toMail($user)->introLines[1];

            return true;
        });
        $code = trim((string) $code, '*');

        assertProblem($this->postJson('/api/v1/auth/login-code/verify', ['email' => $user->email, 'code' => '000000']), 422, 'auth.invalid_code');
        $this->postJson('/api/v1/auth/login-code/verify', ['email' => $user->email, 'code' => $code])->assertOk()->assertJsonPath('status', 'authenticated');
        $this->newBrowser();
        assertProblem($this->postJson('/api/v1/auth/login-code/verify', ['email' => $user->email, 'code' => $code]), 422, 'auth.invalid_code');
    });

    it('answers the same for unknown emails and sends nothing', function () {
        $this->postJson('/api/v1/auth/login-code', ['email' => 'nobody@example.in'])->assertStatus(202)->assertExactJson(['status' => 'sent']);
        Notification::assertNothingSent();
    });
});

describe('password reset', function () {
    it('emails a link to the web app and resets, ending every session and token', function () {
        $tenant = $this->makeTenant();
        $user = $this->makeMember($tenant);
        $token = $this->tokenFor($user, $tenant);
        $this->signIn($user);

        $this->newBrowser()->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertStatus(202);
        $link = null;
        Notification::assertSentTo($user, ResetPasswordLink::class, function (ResetPasswordLink $n) use (&$link) {
            $link = $n->url();

            return true;
        });
        expect($link)->toStartWith('https://app.nexora.test/reset-password?token=');
        parse_str((string) parse_url((string) $link, PHP_URL_QUERY), $query);

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $query['token'], 'email' => $user->email,
            'password' => 'a-brand-new-password', 'password_confirmation' => 'a-brand-new-password',
        ])->assertOk();

        expect($user->refresh()->tokens()->count())->toBe(0)
            ->and(DB::table('user_sessions')->where('user_id', $user->id)->count())->toBe(0);
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'a-brand-new-password'])->assertOk();
        expect($token)->toBeString();
    });

    it('refuses a bad token and answers the same for unknown emails', function () {
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.in'])->assertStatus(202);
        $user = User::factory()->create();

        assertProblem($this->postJson('/api/v1/auth/reset-password', [
            'token' => 'nope', 'email' => $user->email,
            'password' => 'a-brand-new-password', 'password_confirmation' => 'a-brand-new-password',
        ]), 422, 'auth.reset_invalid');
    });
});

describe('Google', function () {
    it('shows Awaiting configuration and never pretends to sign in without credentials', function () {
        $this->getJson('/api/v1/auth/providers')->assertOk()
            ->assertJsonPath('google.status', 'awaiting_configuration')
            ->assertJsonPath('google.label', 'Awaiting configuration');

        $this->get('/auth/google/redirect')->assertRedirect('https://app.nexora.test/login?error=integration.awaiting_configuration');
        $this->get('/auth/google/callback?code=x')->assertRedirect('https://app.nexora.test/login?error=integration.awaiting_configuration');
    });

    it('signs in an existing account whose verified Google email matches', function () {
        config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);
        $user = $this->makeMember($this->makeTenant());

        $google = (new Laravel\Socialite\Two\User)->setRaw(['email_verified' => true])->map(['id' => 'g-123', 'email' => $user->email, 'name' => $user->name]);
        Socialite::shouldReceive('driver->user')->andReturn($google);

        $this->get('/auth/google/callback?code=x&state=y')->assertRedirect('https://app.nexora.test/');
        expect($user->refresh()->google_id)->toBe('g-123');
    });

    it('does not create accounts', function () {
        config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);
        $google = (new Laravel\Socialite\Two\User)->setRaw(['email_verified' => true])->map(['id' => 'g-9', 'email' => 'stranger@example.in']);
        Socialite::shouldReceive('driver->user')->andReturn($google);

        $this->get('/auth/google/callback?code=x')->assertRedirect('https://app.nexora.test/login?error=auth.no_account');
        expect(User::query()->where('email', 'stranger@example.in')->exists())->toBeFalse();
    });
});
