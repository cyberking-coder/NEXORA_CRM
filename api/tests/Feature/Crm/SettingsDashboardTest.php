<?php

declare(strict_types=1);

beforeEach(function () {
    $this->tenant = $this->makeTenant();
    $this->owner = $this->makeMember($this->tenant, 'Owner');
    $this->rep = $this->makeMember($this->tenant, 'Sales rep');
});

it('changes CRM settings with a version check and keeps warm below hot', function () {
    $this->signIn($this->owner);
    $settings = $this->getJson('/api/v1/crm/settings')->assertOk()->json('data');
    expect($settings['duplicates']['on_exact'])->toBe('block');

    $updated = $this->putJson('/api/v1/crm/settings', ['lock_version' => $settings['lock_version'], 'duplicates' => ['on_exact' => 'warn'], 'scoring' => ['hot' => 80]])->assertOk()->json('data');
    expect($updated['duplicates']['on_exact'])->toBe('warn')->and($updated['scoring']['hot'])->toBe(80);

    assertProblem($this->putJson('/api/v1/crm/settings', ['lock_version' => $updated['lock_version'], 'scoring' => ['warm' => 90]]), 422, 'validation.failed');
    assertProblem($this->putJson('/api/v1/crm/settings', ['lock_version' => $settings['lock_version'], 'scoring' => ['hot' => 70]]), 409, 'record.stale');
});

it('keeps CRM configuration to people allowed to configure it', function () {
    $this->signIn($this->rep);

    $this->getJson('/api/v1/crm/settings')->assertOk();
    assertProblem($this->putJson('/api/v1/crm/settings', ['lock_version' => 1]), 403, 'auth.forbidden');
    assertProblem($this->getJson('/api/v1/crm/assignment-rules'), 403, 'auth.forbidden');
    assertProblem($this->postJson('/api/v1/crm/custom-fields', ['entity' => 'lead', 'label' => 'X', 'type' => 'text']), 403, 'auth.forbidden');
    assertProblem($this->putJson('/api/v1/crm/targets', ['month' => '2027-01', 'targets' => []]), 403, 'auth.forbidden');
});

it('saves, edits and deletes assignment rules', function () {
    $this->signIn($this->owner);

    $rule = $this->postJson('/api/v1/crm/assignment-rules', [
        'name' => 'Pune web leads', 'strategy' => 'round_robin', 'user_ids' => [$this->rep->ulid, $this->owner->ulid],
        'conditions' => ['sources' => ['Website'], 'cities' => ['Pune']],
        'working_hours' => ['days' => [1, 2, 3, 4, 5], 'start' => '09:30', 'end' => '18:30'],
        'reassign_after_minutes' => 60,
    ])->assertCreated()->json('data');
    expect(collect($rule['users'])->pluck('id')->sort()->values()->all())->toBe(collect([$this->rep->ulid, $this->owner->ulid])->sort()->values()->all());

    $this->patchJson("/api/v1/crm/assignment-rules/{$rule['id']}", ['lock_version' => $rule['lock_version'], 'name' => 'Pune', 'strategy' => 'user', 'user_ids' => [$this->rep->ulid]])
        ->assertOk()->assertJsonPath('data.strategy', 'user');
    assertProblem($this->postJson('/api/v1/crm/assignment-rules', ['name' => 'Bad', 'strategy' => 'user', 'user_ids' => [$this->rep->ulid, $this->owner->ulid]]), 422, 'validation.failed');
    assertProblem($this->postJson('/api/v1/crm/assignment-rules', ['name' => 'Bad', 'strategy' => 'round_robin', 'user_ids' => ['01J00000000000000000000000']]), 422, 'validation.failed');

    $this->deleteJson("/api/v1/crm/assignment-rules/{$rule['id']}")->assertNoContent();
    expect($this->getJson('/api/v1/crm/assignment-rules')->json('data'))->toBe([]);
});

it('scores leads by rules and rescores on demand', function () {
    $this->signIn($this->owner);
    $this->postJson('/api/v1/crm/scoring-rules', ['name' => 'Referral', 'field' => 'source', 'operator' => 'equals', 'value' => 'Referral', 'points' => 40])->assertCreated();
    $this->postJson('/api/v1/crm/scoring-rules', ['name' => 'Has phone', 'field' => 'has_phone', 'operator' => 'is_true', 'points' => 10])->assertCreated();

    $lead = $this->postJson('/api/v1/leads', ['first_name' => 'Kiran', 'email' => 'k@x.in', 'phone' => '+91 98200 11223', 'source' => 'Referral'])->assertCreated()->json('data');
    expect($lead['score'])->toBe(50);

    $this->postJson('/api/v1/crm/scoring-rules', ['name' => 'Pune', 'field' => 'city', 'operator' => 'equals', 'value' => 'Pune', 'points' => 0])->assertStatus(422);
    $this->postJson('/api/v1/crm/rescore')->assertOk()->assertJsonPath('data.rescored', 1);
});

it('adds custom fields and validates their values on records', function () {
    $this->signIn($this->owner);
    $field = $this->postJson('/api/v1/crm/custom-fields', ['entity' => 'lead', 'label' => 'Budget band', 'type' => 'select', 'options' => ['<1L', '1-5L', '>5L'], 'required' => true])->assertCreated()->json('data');
    expect($field['key'])->toBe('budget_band');
    $twin = $this->postJson('/api/v1/crm/custom-fields', ['entity' => 'lead', 'label' => 'Budget band', 'type' => 'text'])->assertCreated()->json('data');
    expect($twin['key'])->toBe('budget_band_2');
    $this->deleteJson("/api/v1/crm/custom-fields/{$twin['id']}")->assertNoContent();

    $missing = $this->postJson('/api/v1/leads', ['first_name' => 'A', 'email' => 'a@x.in', 'source' => 'Website']);
    assertProblem($missing, 422, 'validation.failed');
    expect($missing->json('errors'))->toHaveKey('custom_fields.budget_band');
    assertProblem($this->postJson('/api/v1/leads', ['first_name' => 'A', 'email' => 'a@x.in', 'source' => 'Website', 'custom_fields' => ['budget_band' => 'lots']]), 422, 'validation.failed');

    $lead = $this->postJson('/api/v1/leads', ['first_name' => 'A', 'email' => 'a@x.in', 'source' => 'Website', 'custom_fields' => ['budget_band' => '1-5L']])->assertCreated()->json('data');
    expect($lead['custom_fields'])->toBe(['budget_band' => '1-5L']);
    expect(collect($this->getJson('/api/v1/crm/custom-fields?entity=lead')->json('data'))->pluck('key')->all())->toBe(['budget_band']);
});

it('sets monthly targets and shows them on the dashboard team table', function () {
    $this->signIn($this->owner);
    $month = now('Asia/Kolkata')->format('Y-m');
    $this->putJson('/api/v1/crm/targets', ['month' => $month, 'targets' => [['member_id' => $this->rep->ulid, 'amount' => 500000]]])->assertOk();
    $this->postJson('/api/v1/deals', ['name' => 'Won one', 'value' => 120000, 'owner_id' => $this->rep->ulid])->assertCreated();
    $pipeline = $this->getJson('/api/v1/pipelines')->json('data.0');
    $won = collect($pipeline['stages'])->firstWhere('kind', 'won')['id'];
    $deal = $this->getJson('/api/v1/deals')->json('data.0');
    $this->postJson("/api/v1/deals/{$deal['id']}/move", ['stage_id' => $won])->assertOk();

    $target = collect($this->getJson("/api/v1/crm/targets?month={$month}")->json('data.targets'))->firstWhere('member.id', $this->rep->ulid);
    expect($target['amount'])->toBe('500000.00');

    $dash = $this->getJson('/api/v1/dashboard?'.http_build_query(range4()))->assertOk()->json('data');
    expect($dash['team'][0])->toBe(['member' => ['id' => $this->rep->ulid, 'name' => $this->rep->name], 'target' => '500000.00', 'won' => '120000.00']);
});

/** @return array<string, string> */
function range4(): array
{
    return [
        'start' => now()->subDays(30)->toIso8601String(), 'end' => now()->toIso8601String(),
        'prev_start' => now()->subDays(60)->toIso8601String(), 'prev_end' => now()->subDays(30)->toIso8601String(),
    ];
}

it('builds the dashboard from the viewer’s own records', function () {
    $this->signIn($this->rep);
    $this->postJson('/api/v1/deals', ['name' => 'Mine', 'value' => 75000])->assertCreated();
    $this->postJson('/api/v1/leads', ['first_name' => 'L', 'email' => 'l@x.in', 'source' => 'Website'])->assertCreated();
    $this->postJson('/api/v1/tasks', ['title' => 'Call back', 'due_at' => now()->addDay()->toIso8601String()])->assertCreated();
    $this->newBrowser()->signIn($this->owner);
    $this->postJson('/api/v1/deals', ['name' => 'Not mine', 'value' => 999999])->assertCreated();

    $this->newBrowser()->signIn($this->rep);
    $dash = $this->getJson('/api/v1/dashboard?'.http_build_query(range4()))->assertOk()->json('data');

    expect($dash['finance_connected'])->toBeFalse()
        ->and($dash['pipeline']['value'])->toBe('75000.00')
        ->and($dash['pipeline']['active_deals'])->toBe(1)
        ->and($dash['funnel'][0])->toBe(['label' => 'Leads', 'count' => 1])
        ->and($dash['upcoming_tasks'][0]['title'])->toBe('Call back')
        ->and(collect($dash['stages'])->sum('count'))->toBe(1);
});

it('sends empty dashboard sections the viewer has no permission for', function () {
    $this->signIn($this->makeMember($this->tenant, 'Accountant'));

    $dash = $this->getJson('/api/v1/dashboard?'.http_build_query(range4()))->assertOk()->json('data');

    expect($dash['sections'])->toMatchArray(['deals' => true, 'leads' => false, 'activities' => false, 'tasks' => false])
        ->and($dash['conversion'])->toBeNull()
        ->and($dash['funnel'])->toBe([])
        ->and($dash['upcoming_tasks'])->toBe([])
        ->and($dash['recent_activity'])->toBe([]);
    assertProblem($this->getJson('/api/v1/dashboard?start=2027-01-01'), 422, 'validation.failed');
});

it('saves personal and shared views', function () {
    $this->signIn($this->rep);
    $view = $this->postJson('/api/v1/views', ['entity' => 'lead', 'name' => 'Hot Pune', 'query' => ['filter' => ['city' => 'Pune'], 'sort' => '-score']])->assertCreated()->json('data');
    assertProblem($this->postJson('/api/v1/views', ['entity' => 'lead', 'name' => 'Team', 'query' => ['sort' => 'name'], 'shared' => true]), 403, 'auth.forbidden');

    $this->newBrowser()->signIn($this->owner);
    $this->postJson('/api/v1/views', ['entity' => 'lead', 'name' => 'Everyone', 'query' => ['sort' => 'name'], 'shared' => true])->assertCreated();
    expect(collect($this->getJson('/api/v1/views?entity=lead')->json('data'))->pluck('name')->all())->toBe(['Everyone']);
    assertProblem($this->deleteJson("/api/v1/views/{$view['id']}"), 404, 'resource.not_found');

    $this->newBrowser()->signIn($this->rep);
    expect(collect($this->getJson('/api/v1/views?entity=lead')->json('data'))->pluck('name')->all())->toBe(['Everyone', 'Hot Pune']);
    $this->patchJson("/api/v1/views/{$view['id']}", ['name' => 'Hot', 'query' => ['sort' => '-score']])->assertOk()->assertJsonPath('data.name', 'Hot');
    $this->deleteJson("/api/v1/views/{$view['id']}")->assertNoContent();
});

it('offers recent records and members for pickers', function () {
    $this->signIn($this->rep);
    $this->postJson('/api/v1/contacts', ['first_name' => 'Pick', 'last_name' => 'Me', 'email' => 'pick@x.in', 'source' => 'Website'])->assertCreated();

    expect($this->getJson('/api/v1/lookups/contact')->assertOk()->json('data.0.name'))->toBe('Pick Me')
        ->and(collect($this->getJson('/api/v1/lookups/member?q='.urlencode($this->owner->name))->json('data'))->pluck('id')->all())->toContain($this->owner->ulid)
        ->and($this->getJson('/api/v1/lookups/deal')->assertOk()->json('data'))->toBe([]);
    assertProblem($this->getJson('/api/v1/lookups/planet'), 422, 'validation.failed');
});
