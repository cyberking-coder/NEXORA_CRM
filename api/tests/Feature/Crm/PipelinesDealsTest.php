<?php

declare(strict_types=1);

use App\Modules\Crm\Models\Deal;
use App\Modules\Crm\Models\UserNotification;
use App\Modules\Tenancy\Support\Tenancy;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->tenant = $this->makeTenant();
    $this->owner = $this->makeMember($this->tenant, 'Owner');
    $this->rep = $this->makeMember($this->tenant, 'Sales rep');
});

/** @return array<string, string> stage key → id */
function stageIds(array $pipeline): array
{
    return collect($pipeline['stages'])->pluck('id', 'key')->all();
}

it('creates the default Sales and Partnerships pipelines on first use', function () {
    $this->signIn($this->rep);

    $pipelines = $this->getJson('/api/v1/pipelines')->assertOk()->json('data');

    expect(collect($pipelines)->pluck('name')->all())->toBe(['Sales', 'Partnerships'])
        ->and(collect($pipelines[0]['stages'])->pluck('key')->all())->toBe(['new', 'qualified', 'proposal', 'negotiation', 'won', 'lost'])
        ->and($pipelines[0]['is_default'])->toBeTrue();
});

it('builds the board with counts, totals and weighted values per stage', function () {
    $this->signIn($this->rep);
    $stages = stageIds($this->getJson('/api/v1/pipelines')->json('data.0'));
    $this->postJson('/api/v1/deals', ['name' => 'A', 'value' => 100000, 'stage_id' => $stages['proposal']])->assertCreated();
    $this->postJson('/api/v1/deals', ['name' => 'B', 'value' => 50000, 'stage_id' => $stages['proposal']])->assertCreated();

    $board = $this->getJson('/api/v1/deals/board?pipeline=Sales')->assertOk()->json('data');
    $proposal = collect($board['stages'])->firstWhere('key', 'proposal');

    expect($proposal['count'])->toBe(2)
        ->and($proposal['value'])->toBe('150000.00')
        ->and($proposal['weighted_value'])->toBe('75000.00')
        ->and(collect($proposal['deals'])->pluck('name')->all())->toBe(['B', 'A'])
        ->and($proposal['has_more'])->toBeFalse();
});

it('moves a deal between two cards with a midpoint position and keeps stage history', function () {
    $this->signIn($this->rep);
    $stages = stageIds($this->getJson('/api/v1/pipelines')->json('data.0'));
    $a = $this->postJson('/api/v1/deals', ['name' => 'A', 'value' => 1, 'stage_id' => $stages['qualified']])->json('data');
    $c = $this->postJson('/api/v1/deals', ['name' => 'C', 'value' => 1, 'stage_id' => $stages['qualified']])->json('data');
    $b = $this->postJson('/api/v1/deals', ['name' => 'B', 'value' => 1, 'stage_id' => $stages['new']])->json('data');

    // Column order is C, A (new cards go on top). Drop B between them.
    $moved = $this->postJson("/api/v1/deals/{$b['id']}/move", ['stage_id' => $stages['qualified'], 'after_id' => $c['id'], 'before_id' => $a['id']])->assertOk()->json('data');

    expect((float) $moved['position'])->toBeGreaterThan((float) $c['position'])->toBeLessThan((float) $a['position']);
    $column = collect($this->getJson('/api/v1/deals/board')->json('data.stages'))->firstWhere('key', 'qualified');
    expect(collect($column['deals'])->pluck('name')->all())->toBe(['C', 'B', 'A']);
    $this->getJson("/api/v1/deals/{$b['id']}")->assertOk()
        ->assertJsonPath('data.stage_history.1.from', 'New lead')
        ->assertJsonPath('data.stage_history.1.to', 'Qualified');
});

it('rebalances a column when positions get too close', function () {
    $this->signIn($this->rep);
    $stages = stageIds($this->getJson('/api/v1/pipelines')->json('data.0'));
    $low = $this->postJson('/api/v1/deals', ['name' => 'Low', 'value' => 1, 'stage_id' => $stages['new']])->json('data');
    $high = $this->postJson('/api/v1/deals', ['name' => 'High', 'value' => 1, 'stage_id' => $stages['new']])->json('data');
    app(Tenancy::class)->run($this->tenant, function () use ($low, $high) {
        Deal::query()->where('ulid', $high['id'])->update(['position' => '10.0000000000']);
        Deal::query()->where('ulid', $low['id'])->update(['position' => '10.0000005000']);
    });
    $x = $this->postJson('/api/v1/deals', ['name' => 'X', 'value' => 1, 'stage_id' => $stages['qualified']])->json('data');

    $this->postJson("/api/v1/deals/{$x['id']}/move", ['stage_id' => $stages['new'], 'after_id' => $high['id'], 'before_id' => $low['id']])->assertOk();

    $names = collect(collect($this->getJson('/api/v1/deals/board')->json('data.stages'))->firstWhere('key', 'new')['deals'])->pluck('name')->all();
    expect($names)->toBe(['High', 'X', 'Low']);
});

it('requires a reason to lose a deal and notifies the owner when someone else wins it', function () {
    $this->signIn($this->owner);
    $stages = stageIds($this->getJson('/api/v1/pipelines')->json('data.0'));
    $deal = $this->postJson('/api/v1/deals', ['name' => 'Big order', 'value' => 900000, 'owner_id' => $this->rep->ulid])->json('data');

    $lost = $this->postJson("/api/v1/deals/{$deal['id']}/move", ['stage_id' => $stages['lost']]);
    assertProblem($lost, 422, 'validation.failed');
    expect($lost->json('errors'))->toHaveKey('lost_reason');

    $this->postJson("/api/v1/deals/{$deal['id']}/move", ['stage_id' => $stages['won']])->assertOk()
        ->assertJsonPath('data.stage.kind', 'won')
        ->assertJsonPath('data.forecast_category', 'closed');
    app(Tenancy::class)->run($this->tenant, fn () => expect(UserNotification::query()->where('user_id', $this->rep->id)->where('kind', 'deal')->count())->toBe(1));
});

it('enforces a stage’s required fields', function () {
    $this->signIn($this->owner);
    $pipeline = $this->getJson('/api/v1/pipelines')->json('data.0');
    $stages = collect($pipeline['stages'])->map(fn ($s) => [
        'id' => $s['id'], 'name' => $s['name'], 'kind' => $s['kind'], 'probability' => $s['probability'],
        'required_fields' => $s['key'] === 'proposal' ? ['value', 'close_date'] : [],
    ])->all();
    $this->putJson("/api/v1/pipelines/{$pipeline['id']}/stages", ['lock_version' => $pipeline['lock_version'], 'stages' => $stages])->assertOk();
    $deal = $this->postJson('/api/v1/deals', ['name' => 'D', 'value' => 0])->json('data');

    $response = $this->postJson("/api/v1/deals/{$deal['id']}/move", ['stage_id' => stageIds($pipeline)['proposal']]);
    assertProblem($response, 422, 'deal.required_fields');
    expect($response->json('errors'))->toHaveKeys(['value', 'close_date']);

    $this->postJson("/api/v1/deals/{$deal['id']}/move", ['stage_id' => stageIds($pipeline)['proposal'], 'value' => 5000, 'close_date' => '2027-01-31'])
        ->assertOk()->assertJsonPath('data.value', '5000.00')->assertJsonPath('data.close_date', '2027-01-31');
});

it('edits stages: renames, adds, and refuses to drop a stage that still has deals', function () {
    $this->signIn($this->owner);
    $pipeline = $this->getJson('/api/v1/pipelines')->json('data.0');
    $keep = collect($pipeline['stages'])->reject(fn ($s) => $s['key'] === 'negotiation')->map(fn ($s) => [
        'id' => $s['id'], 'name' => $s['key'] === 'new' ? 'Fresh' : $s['name'], 'kind' => $s['kind'], 'probability' => $s['probability'],
    ])->values()->all();
    array_splice($keep, 3, 0, [['name' => 'Demo booked', 'kind' => 'open', 'probability' => 60]]);
    $deal = $this->postJson('/api/v1/deals', ['name' => 'N', 'value' => 1, 'stage_id' => stageIds($pipeline)['negotiation']])->json('data');

    $refused = $this->putJson("/api/v1/pipelines/{$pipeline['id']}/stages", ['lock_version' => $pipeline['lock_version'], 'stages' => $keep]);
    assertProblem($refused, 409, 'stages.in_use');

    $updated = $this->putJson("/api/v1/pipelines/{$pipeline['id']}/stages", [
        'lock_version' => $pipeline['lock_version'], 'stages' => $keep,
        'move_deals' => [stageIds($pipeline)['negotiation'] => stageIds($pipeline)['proposal']],
    ])->assertOk()->json('data');

    expect(collect($updated['stages'])->pluck('name')->all())->toBe(['Fresh', 'Qualified', 'Proposal', 'Demo booked', 'Won', 'Lost'])
        ->and(collect($updated['stages'])->firstWhere('name', 'Demo booked')['key'])->toBe('demo_booked');
    $this->getJson("/api/v1/deals/{$deal['id']}")->assertJsonPath('data.stage.key', 'proposal');
});

it('needs exactly one Won and one Lost stage', function () {
    $this->signIn($this->owner);
    $pipeline = $this->getJson('/api/v1/pipelines')->json('data.0');

    $response = $this->putJson("/api/v1/pipelines/{$pipeline['id']}/stages", ['lock_version' => $pipeline['lock_version'], 'stages' => [
        ['name' => 'One', 'kind' => 'open', 'probability' => 10],
        ['name' => 'Two', 'kind' => 'open', 'probability' => 20],
        ['name' => 'Won', 'kind' => 'won', 'probability' => 100],
    ]]);

    assertProblem($response, 422, 'validation.failed');
});

it('lets only pipeline managers change pipelines', function () {
    $this->signIn($this->rep);
    $pipeline = $this->getJson('/api/v1/pipelines')->json('data.0');

    assertProblem($this->postJson('/api/v1/pipelines', ['name' => 'Exports']), 403, 'auth.forbidden');
    assertProblem($this->putJson("/api/v1/pipelines/{$pipeline['id']}/stages", ['lock_version' => 1, 'stages' => []]), 403, 'auth.forbidden');
});

it('adds a pipeline, makes it default and deletes an empty one', function () {
    $this->signIn($this->owner);
    $this->getJson('/api/v1/pipelines');
    $new = $this->postJson('/api/v1/pipelines', ['name' => 'Exports'])->assertCreated()->json('data');

    $this->patchJson("/api/v1/pipelines/{$new['id']}", ['lock_version' => $new['lock_version'], 'is_default' => true])->assertOk()->assertJsonPath('data.is_default', true);
    assertProblem($this->deleteJson("/api/v1/pipelines/{$new['id']}"), 409, 'pipelines.default');
    $sales = collect($this->getJson('/api/v1/pipelines')->json('data'))->firstWhere('name', 'Sales');
    $this->postJson('/api/v1/deals', ['name' => 'Keeps Sales', 'value' => 1, 'stage_id' => $sales['stages'][0]['id']])->assertCreated();
    assertProblem($this->deleteJson("/api/v1/pipelines/{$sales['id']}"), 409, 'pipelines.in_use');
    $partners = collect($this->getJson('/api/v1/pipelines')->json('data'))->firstWhere('name', 'Partnerships');
    $this->deleteJson("/api/v1/pipelines/{$partners['id']}")->assertNoContent();
});

it('forecasts open value by month, weighted by stage probability', function () {
    $this->signIn($this->rep);
    $stages = stageIds($this->getJson('/api/v1/pipelines')->json('data.0'));
    $month = now('Asia/Kolkata')->addMonth()->format('Y-m');
    $this->postJson('/api/v1/deals', ['name' => 'F', 'value' => 200000, 'stage_id' => $stages['proposal'], 'close_date' => $month.'-15', 'forecast_category' => 'commit'])->assertCreated();

    $row = collect($this->getJson('/api/v1/deals/forecast?months=3')->assertOk()->json('data.months'))->firstWhere('month', $month);

    expect($row['open_value'])->toBe('200000.00')
        ->and($row['weighted_value'])->toBe('100000.00')
        ->and($row['by_category']['commit'])->toBe('200000.00');
});

it('updates a deal with optimistic locking and keeps the board visible per owner', function () {
    $this->signIn($this->owner);
    $deal = $this->postJson('/api/v1/deals', ['name' => 'Owner deal', 'value' => 10])->json('data');
    $this->patchJson("/api/v1/deals/{$deal['id']}", ['lock_version' => $deal['lock_version'], 'priority' => 'High'])->assertOk()->assertJsonPath('data.priority', 'High');
    assertProblem($this->patchJson("/api/v1/deals/{$deal['id']}", ['lock_version' => $deal['lock_version'], 'priority' => 'Low']), 409, 'record.stale');

    $this->newBrowser()->signIn($this->rep);
    $counts = collect($this->getJson('/api/v1/deals/board')->json('data.stages'))->sum('count');
    expect($counts)->toBe(0);
    assertProblem($this->getJson("/api/v1/deals/{$deal['id']}"), 404, 'resource.not_found');
});

it('validates a new deal', function () {
    $this->signIn($this->rep);
    $response = $this->postJson('/api/v1/deals', ['value' => -5, 'close_date' => 'soon']);

    assertProblem($response, 422, 'validation.failed');
    expect($response->json('errors'))->toHaveKeys(['name', 'value', 'close_date']);
    app(Tenancy::class)->run($this->tenant, fn () => expect(DB::table('deals')->count())->toBe(0));
});
