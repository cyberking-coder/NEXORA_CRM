<?php

declare(strict_types=1);

use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\InvitationSent;
use App\Modules\Identity\Support\Roles;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => Notification::fake());

/** Sends an invitation as $inviter and returns the token from the email. */
function inviteAndCatchToken($test, string $email, string $role = 'Sales rep'): string
{
    $test->postJson('/api/v1/invitations', ['email' => $email, 'role' => $role])->assertCreated();
    $token = null;
    Notification::assertSentTo(new AnonymousNotifiable, InvitationSent::class, function (InvitationSent $n, $channels, $notifiable) use (&$token, $email) {
        if ($notifiable->routes['mail'] === $email) {
            parse_str((string) parse_url($n->url(), PHP_URL_QUERY), $q);
            $token = $q['token'];
        }

        return true;
    });

    return (string) $token;
}

it('invites a new person who sets a password and lands in the business', function () {
    $tenant = $this->makeTenant('Ganga Textiles');
    $owner = $this->makeMember($tenant, 'Owner');
    $this->signIn($owner);
    $token = inviteAndCatchToken($this, 'neha@example.in', 'Accountant');

    $this->getJson('/api/v1/invitations')->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', 'pending');
    expect(Invitation::withoutGlobalScopes()->first()?->token_hash)->toBe(hash('sha256', $token));

    $this->newBrowser();
    $this->getJson('/api/v1/invitations/preview?token='.$token)->assertOk()
        ->assertJsonPath('business', 'Ganga Textiles')
        ->assertJsonPath('role', 'Accountant')
        ->assertJsonPath('account_exists', false);

    $this->postJson('/api/v1/invitations/accept', [
        'token' => $token, 'name' => 'Neha Joshi', 'password' => 'a-good-password', 'password_confirmation' => 'a-good-password',
    ])->assertCreated();

    $this->getJson('/api/v1/me')->assertOk()
        ->assertJsonPath('tenant.name', 'Ganga Textiles')
        ->assertJsonPath('membership.role', 'Accountant')
        ->assertJsonPath('user.email_verified', true);
    // Used once only.
    assertProblem($this->getJson('/api/v1/invitations/preview?token='.$token), 404, 'invitations.invalid');
});

it('adds an existing account after they sign in as the invited email', function () {
    $tenant = $this->makeTenant('New Biz');
    $owner = $this->makeMember($tenant, 'Owner');
    $existing = $this->makeMember($this->makeTenant('Old Biz'), 'Sales rep', attributes: ['email' => 'ravi@example.in']);
    $someoneElse = $this->makeMember($this->makeTenant('Third'), 'Sales rep');
    $this->signIn($owner);
    $token = inviteAndCatchToken($this, 'ravi@example.in');

    $this->newBrowser();
    assertProblem($this->postJson('/api/v1/invitations/accept', ['token' => $token]), 409, 'invitations.sign_in_required');
    $this->signIn($someoneElse);
    assertProblem($this->postJson('/api/v1/invitations/accept', ['token' => $token]), 403, 'invitations.email_mismatch');

    $this->newBrowser()->signIn($existing);
    $this->postJson('/api/v1/invitations/accept', ['token' => $token])->assertOk()->assertJsonPath('status', 'accepted');
    expect(app(Roles::class)->roleIn($existing, $tenant->id))->toBe('Sales rep');
});

it('refuses expired and revoked invitations', function () {
    $tenant = $this->makeTenant();
    $owner = $this->makeMember($tenant, 'Owner');
    $this->signIn($owner);
    $expiring = inviteAndCatchToken($this, 'a@example.in');
    $revoked = inviteAndCatchToken($this, 'b@example.in');
    $id = collect($this->getJson('/api/v1/invitations')->json('data'))->firstWhere('email', 'b@example.in')['id'];
    $this->deleteJson('/api/v1/invitations/'.$id)->assertNoContent();

    $this->travel(8)->days();
    $this->newBrowser();
    assertProblem($this->getJson('/api/v1/invitations/preview?token='.$expiring), 404, 'invitations.invalid');
    assertProblem($this->getJson('/api/v1/invitations/preview?token='.$revoked), 404, 'invitations.invalid');
    assertProblem($this->getJson('/api/v1/invitations/preview?token=made-up'), 404, 'invitations.invalid');
});

it('replaces an open invitation when the same email is invited again, and resends', function () {
    $tenant = $this->makeTenant();
    $owner = $this->makeMember($tenant, 'Owner');
    $this->signIn($owner);
    $first = inviteAndCatchToken($this, 'c@example.in');
    $this->postJson('/api/v1/invitations', ['email' => 'c@example.in', 'role' => 'Support'])->assertCreated();

    $this->getJson('/api/v1/invitations')->assertJsonCount(1, 'data')->assertJsonPath('data.0.role', 'Support');
    $id = $this->getJson('/api/v1/invitations')->json('data.0.id');
    $this->postJson('/api/v1/invitations/'.$id.'/resend')->assertOk();
    assertProblem($this->newBrowser()->getJson('/api/v1/invitations/preview?token='.$first), 404, 'invitations.invalid');
});

it('stops at the plan’s user limit, counting open invitations', function () {
    $tenant = $this->makeTenant(); // trial plan: 5 users
    $owner = $this->makeMember($tenant, 'Owner');
    foreach (range(1, 3) as $i) {
        $this->makeMember($tenant, 'Sales rep');
    }
    $this->signIn($owner);

    $this->postJson('/api/v1/invitations', ['email' => 'fifth@example.in', 'role' => 'Sales rep'])->assertCreated();
    assertProblem($this->postJson('/api/v1/invitations', ['email' => 'sixth@example.in', 'role' => 'Sales rep']), 403, 'plan.limit_reached');
    $this->getJson('/api/v1/tenant/usage')->assertOk()->assertJsonPath('usage.users.used', 5)->assertJsonPath('usage.users.limit', 5);
});

it('refuses inviting an existing member, and Admins inviting Admins', function () {
    $tenant = $this->makeTenant();
    $admin = $this->makeMember($tenant, 'Admin');
    $rep = $this->makeMember($tenant, 'Sales rep');
    $this->signIn($admin);

    assertProblem($this->postJson('/api/v1/invitations', ['email' => $rep->email, 'role' => 'Support']), 409, 'invitations.already_member');
    assertProblem($this->postJson('/api/v1/invitations', ['email' => 'x@example.in', 'role' => 'Admin']), 403, 'auth.forbidden');
});

it('keeps invitation management to roles with users.manage', function () {
    $tenant = $this->makeTenant();
    $rep = $this->makeMember($tenant, 'Sales manager');
    $this->signIn($rep);

    assertProblem($this->postJson('/api/v1/invitations', ['email' => 'x@example.in', 'role' => 'Sales rep']), 403, 'auth.forbidden');
    expect(User::query()->where('email', 'x@example.in')->exists())->toBeFalse();
});
