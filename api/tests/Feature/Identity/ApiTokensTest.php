<?php

declare(strict_types=1);

use App\Modules\Identity\Models\PersonalAccessToken;
use App\Modules\Identity\Support\Roles;
use Spatie\Activitylog\Models\Activity;

it('creates a token shown once, limited to the business it was made in', function () {
    $tenant = $this->makeTenant('Token Co');
    $other = $this->makeTenant('Elsewhere');
    $owner = $this->makeMember($tenant, 'Owner');
    $this->addMember($other, $owner, 'Owner');
    $this->signIn($owner, $tenant);

    $created = $this->postJson('/api/v1/api-tokens', ['name' => 'n8n', 'abilities' => ['contacts.view', 'tenant.view'], 'expires_in_days' => 30])
        ->assertCreated()->assertJsonPath('abilities', ['contacts.view', 'tenant.view']);
    $plain = $created->json('token');
    expect($plain)->toMatch('/^\d+\|nxr_[A-Za-z0-9]{40}$/')
        ->and(PersonalAccessToken::query()->find($created->json('id'))?->token)->toBe(hash('sha256', explode('|', $plain)[1]));
    $this->getJson('/api/v1/api-tokens')->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.token');
    expect(Activity::query()->where('event', 'api_tokens.created')->exists())->toBeTrue();

    $this->asApiClient()->withToken($plain);
    $this->getJson('/api/v1/tenant')->assertOk()->assertJsonPath('name', 'Token Co');
    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('permissions', ['contacts.view', 'tenant.view']);
});

it('cannot hold abilities beyond the creator’s role', function () {
    $tenant = $this->makeTenant();
    $admin = $this->makeMember($tenant, 'Admin');
    $this->signIn($admin);

    $response = $this->postJson('/api/v1/api-tokens', ['name' => 'x', 'abilities' => ['contacts.view', 'billing.manage']]);
    assertProblem($response, 422, 'api_tokens.ability_not_allowed');
    expect($response->json('errors.abilities.0'))->toContain('billing.manage');
    assertProblem($this->postJson('/api/v1/api-tokens', ['name' => 'x', 'abilities' => ['made.up']]), 422, 'validation.failed');
});

it('applies role ∩ abilities: a token never outlives a role downgrade', function () {
    $tenant = $this->makeTenant();
    $owner = $this->makeMember($tenant, 'Owner');
    $admin = $this->makeMember($tenant, 'Admin');
    $token = $this->tokenFor($admin, $tenant, ['users.view', 'tenant.manage', 'tenant.view']);

    $this->asApiClient()->withToken($token);
    $this->getJson('/api/v1/users')->assertOk();
    // The Admin role allows audit.view, but this token doesn't list it.
    assertProblem($this->getJson('/api/v1/audit-events'), 403, 'auth.forbidden');

    // Downgrade to Read-only: tenant.manage is gone even though the token lists it.
    app(Roles::class)->assign($admin, $tenant, 'Read-only');
    assertProblem($this->patchJson('/api/v1/tenant', ['name' => 'Hacked', 'lock_version' => 1]), 403, 'auth.forbidden');
    $this->getJson('/api/v1/tenant')->assertOk();
});

it('ignores any attempt to pick another business with a token', function () {
    $mine = $this->makeTenant('Mine');
    $theirs = $this->makeTenant('Theirs');
    $user = $this->makeMember($mine, 'Owner');
    $this->addMember($theirs, $user, 'Owner');
    $token = $this->tokenFor($user, $mine);

    $this->asApiClient()->withToken($token);
    $this->getJson('/api/v1/tenant', ['X-Tenant' => $theirs->ulid])->assertJsonPath('name', 'Mine');
    $this->getJson('/api/v1/tenant?tenant='.$theirs->ulid)->assertJsonPath('name', 'Mine');
});

it('rejects expired and revoked tokens', function () {
    $tenant = $this->makeTenant();
    $owner = $this->makeMember($tenant, 'Owner');
    $this->signIn($owner);
    $created = $this->postJson('/api/v1/api-tokens', ['name' => 'short', 'abilities' => ['tenant.view'], 'expires_in_days' => 1])->assertCreated();
    $other = $this->postJson('/api/v1/api-tokens', ['name' => 'revoke-me', 'abilities' => ['tenant.view']])->assertCreated();
    $this->deleteJson('/api/v1/api-tokens/'.$other->json('id'))->assertNoContent();

    $this->asApiClient();
    assertProblem($this->withToken($other->json('token'))->getJson('/api/v1/tenant'), 401, 'auth.unauthenticated');
    $this->withToken($created->json('token'))->getJson('/api/v1/tenant')->assertOk();
    $this->travel(2)->days();
    assertProblem($this->withToken($created->json('token'))->getJson('/api/v1/tenant'), 401, 'auth.unauthenticated');
});

it('only lets roles with api_tokens.manage create tokens, from a browser', function () {
    $tenant = $this->makeTenant();
    $rep = $this->makeMember($tenant, 'Sales rep');
    $owner = $this->makeMember($tenant, 'Owner');
    $this->signIn($rep);
    assertProblem($this->postJson('/api/v1/api-tokens', ['name' => 'x', 'abilities' => ['contacts.view']]), 403, 'auth.forbidden');

    $token = $this->tokenFor($owner, $tenant);
    $this->asApiClient()->withToken($token);
    assertProblem($this->postJson('/api/v1/api-tokens', ['name' => 'x', 'abilities' => ['contacts.view']]), 403, 'auth.session_required');
});

it('uses the 600/min budget for tokens', function () {
    $tenant = $this->makeTenant();
    $owner = $this->makeMember($tenant, 'Owner');
    $this->asApiClient()->withToken($this->tokenFor($owner, $tenant));

    $response = $this->getJson('/api/v1/tenant');
    expect($response->headers->get('X-RateLimit-Limit'))->toBe('600');
});
