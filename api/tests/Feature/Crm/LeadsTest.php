<?php

declare(strict_types=1);

use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\AssignmentRule;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\UserNotification;
use App\Modules\Tenancy\Support\Tenancy;

beforeEach(function () {
    $this->tenant = $this->makeTenant();
    $this->owner = $this->makeMember($this->tenant, 'Owner');
    $this->rep = $this->makeMember($this->tenant, 'Sales rep', attributes: ['name' => 'Priya Rep']);
    $this->rep2 = $this->makeMember($this->tenant, 'Sales rep', attributes: ['name' => 'Arjun Rep']);
});

function newLead(array $overrides = []): array
{
    return array_merge(['first_name' => 'Ravi', 'last_name' => 'Kumar', 'email' => 'Ravi@Example.in', 'phone' => '098765 43210', 'source' => 'Website', 'company_name' => 'Kumar Steel'], $overrides);
}

it('creates a lead with a normalised phone and email, owned by its creator when no rule matches', function () {
    $this->signIn($this->rep);

    $response = $this->postJson('/api/v1/leads', newLead())->assertCreated();

    $response->assertJsonPath('data.name', 'Ravi Kumar')
        ->assertJsonPath('data.email', 'ravi@example.in')
        ->assertJsonPath('data.phone', '+919876543210')
        ->assertJsonPath('data.status', 'New')
        ->assertJsonPath('data.owner.id', $this->rep->ulid)
        ->assertJsonPath('data.lifecycle', 'Lead');
    expect($response->json('data.score_band'))->toBeIn(['Hot', 'Warm', 'Cold']);
});

it('refuses an invalid phone number with a field error', function () {
    $this->signIn($this->rep);

    $response = $this->postJson('/api/v1/leads', newLead(['phone' => '12345']));

    assertProblem($response, 422, 'validation.failed');
    expect($response->json('errors'))->toHaveKey('phone');
});

it('validates required fields and allowed sources', function () {
    $this->signIn($this->rep);

    $response = $this->postJson('/api/v1/leads', ['source' => 'Carrier pigeon']);

    assertProblem($response, 422, 'validation.failed');
    expect($response->json('errors'))->toHaveKeys(['first_name', 'source']);
});

it('blocks an exact duplicate across leads and contacts and lists the match', function () {
    $this->signIn($this->rep);
    $this->postJson('/api/v1/leads', newLead())->assertCreated();

    $response = $this->postJson('/api/v1/leads', newLead(['first_name' => 'Someone', 'email' => null, 'phone' => '+91 98765 43210']));

    assertProblem($response, 409, 'record.duplicate');
    expect($response->json('duplicates.0.type'))->toBe('lead')
        ->and($response->json('duplicates.0.match'))->toBe('phone');
});

it('hides the details of a duplicate the person may not see', function () {
    $this->signIn($this->rep2);
    $this->postJson('/api/v1/leads', newLead())->assertCreated();
    $this->newBrowser()->signIn($this->rep);

    $response = $this->postJson('/api/v1/leads', newLead());

    assertProblem($response, 409, 'record.duplicate');
    expect($response->json('duplicates.0.visible'))->toBeFalse()
        ->and($response->json('duplicates.0.email'))->toBeNull()
        ->and($response->json('duplicates.0.id'))->toBeNull()
        ->and($response->json('duplicates.0.owner.name'))->toBe('Arjun Rep');
});

it('assigns new leads round-robin through an assignment rule', function () {
    app(Tenancy::class)->run($this->tenant, fn () => AssignmentRule::query()->create([
        'name' => 'Website leads', 'strategy' => 'round_robin', 'user_ids' => [$this->rep->id, $this->rep2->id],
        'conditions' => ['sources' => ['Website']], 'active' => true,
    ]));
    $this->signIn($this->owner);

    $owners = collect(range(1, 4))->map(fn ($i) => $this->postJson('/api/v1/leads', newLead(['email' => "l{$i}@example.in", 'phone' => null]))->assertCreated()->json('data.owner.id'));

    expect($owners->countBy()->all())->toBe([$this->rep->ulid => 2, $this->rep2->ulid => 2]);
    app(Tenancy::class)->run($this->tenant, fn () => expect(UserNotification::query()->where('kind', 'lead')->count())->toBe(4));
});

it('shows a sales rep only their own leads, and 404 for others', function () {
    $this->signIn($this->rep2);
    $other = $this->postJson('/api/v1/leads', newLead())->json('data.id');
    $this->newBrowser()->signIn($this->rep);
    $this->postJson('/api/v1/leads', newLead(['email' => 'mine@example.in', 'phone' => null]))->assertCreated();

    $this->getJson('/api/v1/leads')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.email', 'mine@example.in');
    assertProblem($this->getJson("/api/v1/leads/{$other}"), 404, 'resource.not_found');
    assertProblem($this->patchJson("/api/v1/leads/{$other}", ['lock_version' => 1, 'city' => 'Pune']), 404, 'resource.not_found');
});

it('filters, sorts and pages the list', function () {
    $this->signIn($this->owner);
    foreach (['Website', 'Referral', 'Website'] as $i => $source) {
        $this->postJson('/api/v1/leads', newLead(['first_name' => "Lead{$i}", 'email' => "f{$i}@example.in", 'phone' => null, 'source' => $source]))->assertCreated();
    }

    $this->getJson('/api/v1/leads?filter[source]=Website&sort=name&per_page=10')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('meta.per_page', 10)
        ->assertJsonPath('meta.sort', 'name')
        ->assertJsonPath('data.0.first_name', 'Lead0');
});

it('updates with optimistic locking and records the status change on the timeline', function () {
    $this->signIn($this->rep);
    $lead = $this->postJson('/api/v1/leads', newLead())->json('data');

    $this->patchJson("/api/v1/leads/{$lead['id']}", ['lock_version' => $lead['lock_version'], 'status' => 'Unqualified', 'unqualified_reason' => 'No budget'])
        ->assertOk()->assertJsonPath('data.status', 'Unqualified')->assertJsonPath('data.unqualified_reason', 'No budget');
    assertProblem($this->patchJson("/api/v1/leads/{$lead['id']}", ['lock_version' => $lead['lock_version'], 'city' => 'Pune']), 409, 'record.stale');
    app(Tenancy::class)->run($this->tenant, fn () => expect(Activity::query()->where('type', 'change')->count())->toBe(1));
});

it('requires a reason when a lead is unqualified', function () {
    $this->signIn($this->rep);
    $lead = $this->postJson('/api/v1/leads', newLead())->json('data');

    $response = $this->patchJson("/api/v1/leads/{$lead['id']}", ['lock_version' => $lead['lock_version'], 'status' => 'Unqualified']);

    assertProblem($response, 422, 'validation.failed');
    expect($response->json('errors'))->toHaveKey('unqualified_reason');
});

it('converts a lead into a company, contact and deal in one step', function () {
    $this->signIn($this->rep);
    $lead = $this->postJson('/api/v1/leads', newLead())->json('data');
    $this->postJson('/api/v1/activities', ['subject' => 'lead', 'id' => $lead['id'], 'type' => 'call', 'body' => 'Interested in 200 units'])->assertCreated();

    $response = $this->postJson("/api/v1/leads/{$lead['id']}/convert", [
        'new_company' => 'Kumar Steel Pvt Ltd',
        'deal' => ['name' => 'Kumar Steel – 200 units', 'value' => 250000],
    ])->assertOk();

    $response->assertJsonPath('data.lead.status', 'Converted');
    $contactId = $response->json('data.contact_id');
    $this->getJson("/api/v1/contacts/{$contactId}")->assertOk()
        ->assertJsonPath('data.email', 'ravi@example.in')
        ->assertJsonPath('data.company.name', 'Kumar Steel Pvt Ltd')
        ->assertJsonPath('data.deals.0.name', 'Kumar Steel – 200 units')
        ->assertJsonPath('data.deals.0.stage.key', 'new');
    // The call logged on the lead now shows on the contact too.
    expect(collect($this->getJson("/api/v1/contacts/{$contactId}")->json('data.activities'))->pluck('type'))->toContain('call');

    assertProblem($this->postJson("/api/v1/leads/{$lead['id']}/convert", []), 409, 'lead.already_converted');
    assertProblem($this->patchJson("/api/v1/leads/{$lead['id']}", ['lock_version' => 99, 'city' => 'Pune']), 409, 'lead.converted');
    app(Tenancy::class)->run($this->tenant, fn () => expect(Contact::query()->count())->toBe(1));
});

it('refuses to convert with a deal when the person may not create deals', function () {
    $support = $this->makeMember($this->tenant, 'Support');
    $this->signIn($this->owner);
    $lead = $this->postJson('/api/v1/leads', newLead(['owner_id' => $support->ulid]))->json('data');
    // Support may not convert at all.
    $this->newBrowser()->signIn($support);
    assertProblem($this->postJson("/api/v1/leads/{$lead['id']}/convert", ['deal' => ['name' => 'X', 'value' => 1]]), 403, 'auth.forbidden');
});

it('merges a duplicate lead into another', function () {
    $this->signIn($this->owner);
    $a = $this->postJson('/api/v1/leads', newLead(['phone' => null]))->json('data');
    $b = $this->postJson('/api/v1/leads', newLead(['first_name' => 'R', 'email' => null, 'phone' => '+919999911111', 'city' => 'Indore']))->json('data');

    $this->postJson("/api/v1/leads/{$a['id']}/merge", ['duplicate_id' => $b['id']])->assertOk()
        ->assertJsonPath('data.phone', '+919999911111')
        ->assertJsonPath('data.city', 'Indore');
    assertProblem($this->getJson("/api/v1/leads/{$b['id']}"), 404, 'resource.not_found');
    assertProblem($this->postJson("/api/v1/leads/{$a['id']}/merge", ['duplicate_id' => $a['id']]), 422, 'merge.same_record');
});

it('deletes and restores leads', function () {
    $this->signIn($this->owner);
    $lead = $this->postJson('/api/v1/leads', newLead())->json('data');

    $this->postJson('/api/v1/leads/delete', ['ids' => [$lead['id']]])->assertOk()->assertJsonPath('data.deleted.0', $lead['id']);
    $this->getJson('/api/v1/leads')->assertJsonPath('meta.total', 0);
    $this->postJson('/api/v1/leads/restore', ['ids' => [$lead['id']]])->assertOk()->assertJsonPath('data.restored.0', $lead['id']);
    $this->getJson('/api/v1/leads')->assertJsonPath('meta.total', 1);
});

it('denies leads to roles without the permission', function () {
    $accountant = $this->makeMember($this->tenant, 'Accountant');
    $readOnly = $this->makeMember($this->tenant, 'Read-only');

    $this->signIn($accountant);
    assertProblem($this->getJson('/api/v1/leads'), 403, 'auth.forbidden');
    $this->newBrowser()->signIn($readOnly);
    $this->getJson('/api/v1/leads')->assertOk();
    assertProblem($this->postJson('/api/v1/leads', newLead()), 403, 'auth.forbidden');
});

it('checks for duplicates while typing', function () {
    $this->signIn($this->owner);
    $this->postJson('/api/v1/leads', newLead())->assertCreated();

    $this->postJson('/api/v1/leads/duplicates', ['email' => 'RAVI@example.in'])->assertOk()->assertJsonPath('data.exact.0.match', 'email');
    $this->postJson('/api/v1/leads/duplicates', ['name' => 'Ravi Kumar', 'company_name' => 'Kumar Steel'])->assertOk()->assertJsonCount(1, 'data.similar');
});

it('counts leads against the plan’s contact limit', function () {
    $this->tenant->plan->forceFill(['limits' => array_merge($this->tenant->plan->limits, ['contacts' => 1])])->save();
    $this->signIn($this->owner);
    $this->postJson('/api/v1/leads', newLead())->assertCreated();

    assertProblem($this->postJson('/api/v1/leads', newLead(['email' => 'two@example.in', 'phone' => null])), 403, 'plan.limit_reached');
});
