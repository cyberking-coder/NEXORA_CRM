<?php

declare(strict_types=1);

use App\Modules\Identity\Support\Roles;

it('lists members with roles, searchable and paginated', function () {
    $tenant = $this->makeTenant();
    $owner = $this->makeMember($tenant, 'Owner', attributes: ['name' => 'Zara Owner']);
    $this->makeMember($tenant, 'Sales rep', attributes: ['name' => 'Arjun Rep', 'email' => 'arjun@example.in']);
    $this->makeMember($this->makeTenant('Other'), 'Sales rep', attributes: ['name' => 'Elsewhere']);
    $this->signIn($owner);

    $this->getJson('/api/v1/users')->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.name', 'Arjun Rep')
        ->assertJsonPath('data.0.role', 'Sales rep')
        ->assertJsonPath('data.1.role', 'Owner');
    $this->getJson('/api/v1/users?search=arjun@')->assertJsonPath('meta.total', 1);
});

it('lets an Owner change a role, ending that person’s sessions in this business', function () {
    $tenant = $this->makeTenant();
    $owner = $this->makeMember($tenant, 'Owner');
    $rep = $this->makeMember($tenant, 'Sales rep');
    $this->signIn($rep);
    $repBrowser = $this->cookieJar;

    $this->newBrowser()->signIn($owner);
    $this->patchJson('/api/v1/users/'.$rep->ulid, ['role' => 'Sales manager', 'lock_version' => 1])
        ->assertOk()->assertJsonPath('role', 'Sales manager')->assertJsonPath('lock_version', 1);

    expect(app(Roles::class)->roleIn($rep, $tenant->id))->toBe('Sales manager');
    // Their session was destroyed in the store: that browser is signed out.
    $this->cookieJar = $repBrowser;
    assertProblem($this->getJson('/api/v1/me'), 401, 'auth.unauthenticated');
});

it('does not let an Admin create Admins or touch Owners', function () {
    $tenant = $this->makeTenant();
    $owner = $this->makeMember($tenant, 'Owner');
    $admin = $this->makeMember($tenant, 'Admin');
    $rep = $this->makeMember($tenant, 'Sales rep');
    $this->signIn($admin);

    assertProblem($this->patchJson('/api/v1/users/'.$rep->ulid, ['role' => 'Admin', 'lock_version' => 1]), 403, 'auth.forbidden');
    assertProblem($this->patchJson('/api/v1/users/'.$owner->ulid, ['role' => 'Sales rep', 'lock_version' => 1]), 403, 'auth.forbidden');
    assertProblem($this->deleteJson('/api/v1/users/'.$owner->ulid), 403, 'auth.forbidden');
    $this->patchJson('/api/v1/users/'.$rep->ulid, ['role' => 'Support', 'lock_version' => 1])->assertOk();
});

it('always keeps at least one Owner', function () {
    $tenant = $this->makeTenant();
    $owner = $this->makeMember($tenant, 'Owner');
    $second = $this->makeMember($tenant, 'Owner');
    $this->signIn($owner);

    $this->patchJson('/api/v1/users/'.$second->ulid, ['role' => 'Admin', 'lock_version' => 1])->assertOk();
    // Now $owner is the only Owner: nobody can demote or remove them, and they can't demote themselves.
    assertProblem($this->patchJson('/api/v1/users/'.$owner->ulid, ['role' => 'Admin', 'lock_version' => 1]), 409, 'members.self_change');
    $this->newBrowser()->signIn($second->refresh());
    assertProblem($this->patchJson('/api/v1/users/'.$owner->ulid, ['role' => 'Admin', 'lock_version' => 1]), 403, 'auth.forbidden');
});

it('refuses a stale lock_version', function () {
    $tenant = $this->makeTenant();
    $owner = $this->makeMember($tenant, 'Owner');
    $rep = $this->makeMember($tenant, 'Sales rep');
    $this->signIn($owner);

    $this->patchJson('/api/v1/users/'.$rep->ulid, ['status' => 'suspended', 'lock_version' => 1])->assertOk()->assertJsonPath('lock_version', 2);
    assertProblem($this->patchJson('/api/v1/users/'.$rep->ulid, ['status' => 'active', 'lock_version' => 1]), 409, 'record.stale');
});

it('removes a member, their tokens and sessions for this business only', function () {
    $tenant = $this->makeTenant();
    $other = $this->makeTenant('Other Co');
    $owner = $this->makeMember($tenant, 'Owner');
    $rep = $this->makeMember($tenant, 'Sales rep');
    $this->addMember($other, $rep, 'Sales rep');
    $tokenHere = $this->tokenFor($rep, $tenant);
    $tokenThere = $this->tokenFor($rep, $other);
    $this->signIn($owner);

    $this->deleteJson('/api/v1/users/'.$rep->ulid)->assertNoContent();

    $this->getJson('/api/v1/users')->assertJsonPath('meta.total', 1);
    expect(app(Roles::class)->roleIn($rep, $tenant->id))->toBeNull();
    $this->asApiClient();
    assertProblem($this->withToken($tokenHere)->getJson('/api/v1/tenant'), 401, 'auth.unauthenticated');
    $this->withToken($tokenThere)->getJson('/api/v1/tenant')->assertOk()->assertJsonPath('name', 'Other Co');
});

it('suspended members lose access at once', function () {
    $tenant = $this->makeTenant();
    $owner = $this->makeMember($tenant, 'Owner');
    $rep = $this->makeMember($tenant, 'Sales rep');
    $this->signIn($owner);
    $this->patchJson('/api/v1/users/'.$rep->ulid, ['status' => 'suspended', 'lock_version' => 1])->assertOk();

    $this->newBrowser()->signIn($rep);
    assertProblem($this->getJson('/api/v1/tenant'), 403, 'tenant.no_access');
    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('tenant', null)->assertJsonPath('permissions', []);
});

it('lets members see the team but not manage it', function () {
    $tenant = $this->makeTenant();
    $rep = $this->makeMember($tenant, 'Sales rep');
    $other = $this->makeMember($tenant, 'Sales rep');
    $this->signIn($rep);

    $this->getJson('/api/v1/users')->assertOk();
    assertProblem($this->patchJson('/api/v1/users/'.$other->ulid, ['role' => 'Owner', 'lock_version' => 1]), 403, 'auth.forbidden');
    assertProblem($this->deleteJson('/api/v1/users/'.$other->ulid), 403, 'auth.forbidden');
});

it('lists roles and permissions', function () {
    $tenant = $this->makeTenant();
    $owner = $this->makeMember($tenant, 'Owner');
    $this->makeMember($tenant, 'Sales rep');
    $this->signIn($owner);

    $roles = $this->getJson('/api/v1/roles')->assertOk()->assertJsonCount(7, 'data');
    expect(collect($roles->json('data'))->firstWhere('name', 'Sales rep')['members'])->toBe(1);
    $this->getJson('/api/v1/permissions')->assertOk()->assertJsonStructure(['data' => ['contacts', 'invoices']]);
});
