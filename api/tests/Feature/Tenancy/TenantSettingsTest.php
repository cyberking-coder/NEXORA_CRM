<?php

declare(strict_types=1);

use App\Modules\Tenancy\Models\Tenant;
use App\Support\Idempotency\IdempotencyKey;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    $this->tenant = $this->makeTenant('Narmada Agro');
    $this->owner = $this->makeMember($this->tenant, 'Owner');
    $this->signIn($this->owner);
});

it('edits company details with optimistic locking', function () {
    $this->patchJson('/api/v1/tenant', [
        'lock_version' => 1,
        'legal_name' => 'Narmada Agro Private Limited',
        'gstin' => '27AAPFU0939F1ZV',
        'billing_address' => ['line1' => '12 MG Road', 'city' => 'Pune', 'state' => 'Maharashtra', 'pincode' => '411001'],
        'fy_start_month' => 4,
    ])->assertOk()
        ->assertJsonPath('lock_version', 2)
        ->assertJsonPath('state_code', '27')
        ->assertJsonPath('gstin', '27AAPFU0939F1ZV');

    assertProblem($this->patchJson('/api/v1/tenant', ['lock_version' => 1, 'name' => 'Lost update']), 409, 'record.stale');
    expect(Tenant::query()->find($this->tenant->id)?->name)->toBe('Narmada Agro');
});

it('validates GSTIN, PIN code and timezone', function () {
    $response = $this->patchJson('/api/v1/tenant', [
        'lock_version' => 1, 'gstin' => '27ABC', 'billing_address' => ['pincode' => '0123'], 'timezone' => 'Mars/Olympus',
    ]);

    assertProblem($response, 422, 'validation.failed');
    expect($response->json('errors'))->toHaveKeys(['gstin', 'billing_address.pincode', 'timezone']);
});

it('replays a write with the same Idempotency-Key instead of repeating it', function () {
    $first = $this->postJson('/api/v1/teams', ['name' => 'West'], ['Idempotency-Key' => 'team-west-0001'])->assertCreated();
    $again = $this->postJson('/api/v1/teams', ['name' => 'West'], ['Idempotency-Key' => 'team-west-0001'])->assertCreated();

    $again->assertHeader('Idempotent-Replayed', 'true');
    expect($again->json())->toBe($first->json());
    $this->getJson('/api/v1/teams')->assertJsonCount(1, 'data');
});

it('refuses an Idempotency-Key reused for a different request', function () {
    $this->postJson('/api/v1/teams', ['name' => 'West'], ['Idempotency-Key' => 'reused-key-0001'])->assertCreated();

    assertProblem($this->postJson('/api/v1/teams', ['name' => 'East'], ['Idempotency-Key' => 'reused-key-0001']), 422, 'idempotency.key_reused');
});

it('says a request is still running when the same key arrives meanwhile', function () {
    // Simulate the first request holding the key's lock.
    $scope = hash('sha256', implode('|', [$this->tenant->id, $this->owner->id, 'in-flight-0001']));
    $lock = Cache::lock('idempotency:'.$scope, 60);
    $lock->get();

    assertProblem($this->postJson('/api/v1/teams', ['name' => 'X'], ['Idempotency-Key' => 'in-flight-0001']), 409, 'idempotency.in_progress');
    $lock->release();
});

it('keeps keys apart per business and caller, and forgets them after 24 hours', function () {
    $this->postJson('/api/v1/teams', ['name' => 'North'], ['Idempotency-Key' => 'shared-key-0001'])->assertCreated();
    $other = $this->makeTenant('Other');
    $otherOwner = $this->makeMember($other, 'Owner');
    $this->newBrowser()->signIn($otherOwner);

    $this->postJson('/api/v1/teams', ['name' => 'South'], ['Idempotency-Key' => 'shared-key-0001'])
        ->assertCreated()->assertHeaderMissing('Idempotent-Replayed')->assertJsonPath('name', 'South');

    $this->travel(25)->hours();
    $this->artisan('model:prune', ['--model' => [IdempotencyKey::class]])->assertSuccessful();
    expect(IdempotencyKey::query()->count())->toBe(0);
});

it('rejects a malformed Idempotency-Key', function () {
    assertProblem($this->postJson('/api/v1/teams', ['name' => 'X'], ['Idempotency-Key' => 'bad key!']), 422, 'idempotency.key_invalid');
});

it('manages teams: unique names, rename with lock_version, delete unassigns members', function () {
    $rep = $this->makeMember($this->tenant, 'Sales rep');
    $team = $this->postJson('/api/v1/teams', ['name' => 'Retail'])->assertCreated()->json();
    assertProblem($this->postJson('/api/v1/teams', ['name' => 'Retail']), 422, 'validation.failed');
    $this->patchJson('/api/v1/users/'.$rep->ulid, ['team' => $team['id'], 'lock_version' => 1])->assertOk()->assertJsonPath('team.name', 'Retail');

    $this->patchJson('/api/v1/teams/'.$team['id'], ['name' => 'Retail South', 'lock_version' => 1])->assertOk()->assertJsonPath('members', 1);
    assertProblem($this->patchJson('/api/v1/teams/'.$team['id'], ['name' => 'Stale', 'lock_version' => 1]), 409, 'record.stale');

    $this->deleteJson('/api/v1/teams/'.$team['id'])->assertNoContent();
    $this->getJson('/api/v1/users?search='.urlencode($rep->email))->assertJsonPath('data.0.team', null);
    $this->postJson('/api/v1/teams', ['name' => 'Retail South'])->assertCreated();
});

it('refuses everyone when the business is suspended', function () {
    $this->tenant->forceFill(['status' => Tenant::STATUS_SUSPENDED])->save();

    assertProblem($this->getJson('/api/v1/tenant'), 403, 'tenant.suspended');
    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('tenant.status', 'suspended')->assertJsonPath('permissions', []);
});
