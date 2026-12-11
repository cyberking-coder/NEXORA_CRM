<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserSession;
use App\Modules\Identity\Notifications\VerifyEmailCode;
use Illuminate\Support\Facades\Notification;
use PragmaRX\Google2FA\Google2FA;

beforeEach(fn () => Notification::fake());

it('bootstraps the app with GET /me', function () {
    $tenant = $this->makeTenant('Kaveri Foods');
    $other = $this->makeTenant('Second Co');
    $user = $this->makeMember($tenant, 'Sales manager');
    $this->addMember($other, $user, 'Read-only');

    $this->signIn($user);

    $me = $this->getJson('/api/v1/me')->assertOk();
    $me->assertJsonPath('user.email', $user->email)
        ->assertJsonPath('tenant.name', 'Kaveri Foods')
        ->assertJsonPath('membership.role', 'Sales manager')
        ->assertJsonPath('membership.visibility', 'team')
        ->assertJsonPath('two_factor_required', false)
        ->assertJsonCount(2, 'tenants');
    expect($me->json('permissions'))->toContain('deals.update')->not->toContain('billing.manage');
});

it('needs a session to see /me', function () {
    assertProblem($this->getJson('/api/v1/me'), 401, 'auth.unauthenticated');
});

it('switches business, starting a new session id', function () {
    $a = $this->makeTenant('A Co');
    $b = $this->makeTenant('B Co');
    $user = $this->makeMember($a, 'Sales rep');
    $this->addMember($b, $user, 'Accountant');
    $this->signIn($user);
    $before = $this->cookieJar[config('session.cookie')];

    $this->postJson('/api/v1/me/switch-tenant', ['tenant' => $b->ulid])->assertOk()
        ->assertJsonPath('tenant.name', 'B Co')
        ->assertJsonPath('membership.role', 'Accountant');

    expect($this->cookieJar[config('session.cookie')])->not->toBe($before);
    $this->getJson('/api/v1/tenant')->assertOk()->assertJsonPath('name', 'B Co');
    expect(UserSession::query()->where('user_id', $user->id)->count())->toBe(1);
    // The choice is remembered for the next sign-in.
    $this->newBrowser()->signIn($user);
    $this->getJson('/api/v1/me')->assertJsonPath('tenant.name', 'B Co');
});

it('cannot switch to a business the person is not in', function () {
    $user = $this->makeMember($this->makeTenant());
    $stranger = $this->makeTenant('Not Mine');
    $this->signIn($user);

    assertProblem($this->postJson('/api/v1/me/switch-tenant', ['tenant' => $stranger->ulid]), 404, 'resource.not_found');
});

it('changes the password and ends every other session and API token', function () {
    $tenant = $this->makeTenant();
    $user = $this->makeMember($tenant);
    $token = $this->tokenFor($user, $tenant);
    $this->signIn($user);
    $first = $this->cookieJar;
    $this->newBrowser()->signIn($user);

    $this->putJson('/api/v1/me/password', [
        'current_password' => 'correct-horse-battery',
        'password' => 'another-long-password',
        'password_confirmation' => 'another-long-password',
    ])->assertOk()->assertJsonPath('sessions_ended', 1)->assertJsonPath('tokens_revoked', 1);

    $this->getJson('/api/v1/me')->assertOk();
    $this->cookieJar = $first;
    assertProblem($this->getJson('/api/v1/me'), 401, 'auth.unauthenticated');
    $this->asApiClient();
    assertProblem($this->withToken($token)->getJson('/api/v1/me'), 401, 'auth.unauthenticated');
});

it('refuses a wrong current password', function () {
    $user = $this->makeMember($this->makeTenant());
    $this->signIn($user);

    assertProblem($this->putJson('/api/v1/me/password', [
        'current_password' => 'nope', 'password' => 'another-long-password', 'password_confirmation' => 'another-long-password',
    ]), 422, 'validation.failed');
});

it('lists sessions and revokes another device', function () {
    $user = $this->makeMember($this->makeTenant());
    $this->signIn($user);
    $phone = $this->cookieJar;
    $this->newBrowser()->signIn($user);

    $list = $this->getJson('/api/v1/me/sessions')->assertOk()->assertJsonCount(2, 'data');
    $other = collect($list->json('data'))->firstWhere('current', false);
    $current = collect($list->json('data'))->firstWhere('current', true);

    assertProblem($this->deleteJson('/api/v1/me/sessions/'.$current['id']), 409, 'auth.current_session');
    $this->deleteJson('/api/v1/me/sessions/'.$other['id'])->assertNoContent();

    $this->cookieJar = $phone;
    assertProblem($this->getJson('/api/v1/me'), 401, 'auth.unauthenticated');
});

it('cannot see or revoke someone else’s session', function () {
    $tenant = $this->makeTenant();
    $alice = $this->makeMember($tenant);
    $bob = $this->makeMember($tenant);
    $this->signIn($bob);
    $bobSession = UserSession::query()->where('user_id', $bob->id)->value('id');

    $this->newBrowser()->signIn($alice);
    $this->getJson('/api/v1/me/sessions')->assertJsonCount(1, 'data');
    assertProblem($this->deleteJson('/api/v1/me/sessions/'.$bobSession), 404, 'resource.not_found');
});

it('ends a session after 30 days even if it was used every day', function () {
    $user = $this->makeMember($this->makeTenant());
    $this->signIn($user);

    // Active every 7 hours (inside the 8-hour idle limit) right up to the 30-day mark.
    $limit = now()->addDays(30);
    while (now()->addHours(7)->lt($limit)) {
        $this->travel(7)->hours();
        $this->getJson('/api/v1/me')->assertOk();
    }
    $this->travel(7)->hours();

    assertProblem($this->getJson('/api/v1/me'), 401, 'auth.session_expired');
});

it('ends a session after 8 hours without activity', function () {
    $user = $this->makeMember($this->makeTenant());
    $this->signIn($user);

    $this->travel(8)->hours();
    $this->travel(1)->minutes();

    assertProblem($this->getJson('/api/v1/me'), 401, 'auth.unauthenticated');
});

it('turns on two-factor with a QR code and recovery codes', function () {
    $user = $this->makeMember($this->makeTenant(), 'Sales rep');
    $this->signIn($user);

    assertProblem($this->postJson('/api/v1/me/two-factor', ['password' => 'wrong']), 422, 'auth.password_confirmation');
    $setup = $this->postJson('/api/v1/me/two-factor', ['password' => 'correct-horse-battery'])->assertOk();
    expect($setup->json('qr_svg'))->toContain('<svg')
        ->and($setup->json('otpauth_url'))->toStartWith('otpauth://totp/');
    $this->getJson('/api/v1/me')->assertJsonPath('user.two_factor_enabled', false);

    assertProblem($this->postJson('/api/v1/me/two-factor/confirm', ['code' => '000000']), 422, 'auth.invalid_code');
    $codes = $this->postJson('/api/v1/me/two-factor/confirm', ['code' => app(Google2FA::class)->getCurrentOtp($setup->json('secret'))])
        ->assertOk()->json('recovery_codes');

    expect($codes)->toHaveCount(8);
    $this->getJson('/api/v1/me')->assertJsonPath('user.two_factor_enabled', true);
    $this->deleteJson('/api/v1/me/two-factor', ['password' => 'correct-horse-battery'])->assertNoContent();
});

it('does not let an Owner turn two-factor off', function () {
    $owner = $this->makeMember($this->makeTenant(), 'Owner');
    $this->signIn($owner);

    assertProblem($this->deleteJson('/api/v1/me/two-factor', ['password' => 'correct-horse-battery']), 409, 'auth.two_factor_required');
});

it('blocks an Admin without two-factor from the app but lets them set it up', function () {
    $tenant = $this->makeTenant();
    $admin = $this->makeMember($tenant, 'Admin', twoFactor: false);
    $this->signIn($admin);

    assertProblem($this->getJson('/api/v1/users'), 403, 'auth.two_factor_required');
    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('two_factor_required', true);
    $this->postJson('/api/v1/me/two-factor', ['password' => 'correct-horse-battery'])->assertOk();
});

it('verifies the email address with a code', function () {
    $user = $this->makeMember($this->makeTenant(), attributes: ['email_verified_at' => null]);
    $this->signIn($user);
    $code = null;

    $this->postJson('/api/v1/me/email/verification-code')->assertStatus(202);
    Notification::assertSentTo($user, VerifyEmailCode::class, function ($n) use (&$code, $user) {
        $code = trim((string) $n->toMail($user)->introLines[1], '*');

        return true;
    });

    $this->postJson('/api/v1/me/email/verify', ['code' => $code])->assertOk()->assertJsonPath('user.email_verified', true);
});

it('updates the profile', function () {
    $user = $this->makeMember($this->makeTenant());
    $this->signIn($user);

    $this->patchJson('/api/v1/me', ['name' => 'New Name', 'phone' => '+91 98200 00000'])->assertOk()->assertJsonPath('user.name', 'New Name');
    expect(User::query()->find($user->id)?->phone)->toBe('+91 98200 00000');
});

it('keeps account security actions away from API tokens', function () {
    $tenant = $this->makeTenant();
    $user = $this->makeMember($tenant);
    $token = $this->tokenFor($user, $tenant);
    $this->asApiClient()->withToken($token);

    $this->getJson('/api/v1/me')->assertOk();
    assertProblem($this->putJson('/api/v1/me/password', []), 403, 'auth.session_required');
    assertProblem($this->getJson('/api/v1/me/sessions'), 403, 'auth.session_required');
    assertProblem($this->postJson('/api/v1/me/switch-tenant', ['tenant' => $tenant->ulid]), 403, 'auth.session_required');
});
