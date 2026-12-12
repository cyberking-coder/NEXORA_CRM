<?php

declare(strict_types=1);

use App\Modules\Crm\Models\AssignmentRule;
use App\Modules\Crm\Models\BulkOperation;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\CustomFieldDefinition;
use App\Modules\Crm\Models\Deal;
use App\Modules\Crm\Models\Document;
use App\Modules\Crm\Models\File;
use App\Modules\Crm\Models\Import;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Pipeline;
use App\Modules\Crm\Models\SavedView;
use App\Modules\Crm\Models\ScoringRule;
use App\Modules\Crm\Models\Task;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Exceptions\MissingTenantContext;
use App\Modules\Tenancy\Models\Team;
use App\Modules\Tenancy\Support\Tenancy;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Fixtures\RecordTenantJob;

/*
| G1: tenant isolation proof. Every request below is made by a fully privileged Owner of
| business B against records of business A, and must behave as if the record did not exist.
*/

/**
 * Every tenant route that takes a record id, and how to point it at business A's record.
 * The meta-test at the bottom fails when a new route is added without a case here.
 *
 * @return array<string, array{0: string, 1: callable(array<string, mixed>): string, 2?: array<string, mixed>}>
 */
function crossTenantCases(): array
{
    return [
        'PATCH api/v1/users/{member}' => ['PATCH', fn ($a) => '/api/v1/users/'.$a['user']->ulid, ['role' => 'Read-only', 'lock_version' => 1]],
        'DELETE api/v1/users/{member}' => ['DELETE', fn ($a) => '/api/v1/users/'.$a['user']->ulid],
        'POST api/v1/invitations/{invitation}/resend' => ['POST', fn ($a) => '/api/v1/invitations/'.$a['invitation']->ulid.'/resend'],
        'DELETE api/v1/invitations/{invitation}' => ['DELETE', fn ($a) => '/api/v1/invitations/'.$a['invitation']->ulid],
        'DELETE api/v1/api-tokens/{token}' => ['DELETE', fn ($a) => '/api/v1/api-tokens/'.$a['token']],
        'PATCH api/v1/teams/{team}' => ['PATCH', fn ($a) => '/api/v1/teams/'.$a['team']->ulid, ['name' => 'Renamed', 'lock_version' => 1]],
        'DELETE api/v1/teams/{team}' => ['DELETE', fn ($a) => '/api/v1/teams/'.$a['team']->ulid],

        // CRM & sales (Phase 3)
        'GET api/v1/leads/{lead}' => ['GET', fn ($a) => '/api/v1/leads/'.$a['lead']],
        'PATCH api/v1/leads/{lead}' => ['PATCH', fn ($a) => '/api/v1/leads/'.$a['lead'], ['lock_version' => 1, 'city' => 'Taken']],
        'POST api/v1/leads/{lead}/convert' => ['POST', fn ($a) => '/api/v1/leads/'.$a['lead'].'/convert', []],
        'POST api/v1/leads/{lead}/merge' => ['POST', fn ($a) => '/api/v1/leads/'.$a['lead'].'/merge', ['duplicate_id' => '01J00000000000000000000000']],
        'GET api/v1/contacts/{contact}' => ['GET', fn ($a) => '/api/v1/contacts/'.$a['contact']],
        'PATCH api/v1/contacts/{contact}' => ['PATCH', fn ($a) => '/api/v1/contacts/'.$a['contact'], ['lock_version' => 1, 'city' => 'Taken']],
        'POST api/v1/contacts/{contact}/merge' => ['POST', fn ($a) => '/api/v1/contacts/'.$a['contact'].'/merge', ['duplicate_id' => '01J00000000000000000000000']],
        'PUT api/v1/contacts/{contact}/follow' => ['PUT', fn ($a) => '/api/v1/contacts/'.$a['contact'].'/follow'],
        'DELETE api/v1/contacts/{contact}/follow' => ['DELETE', fn ($a) => '/api/v1/contacts/'.$a['contact'].'/follow'],
        'GET api/v1/contacts/{contact}/personal-data' => ['GET', fn ($a) => '/api/v1/contacts/'.$a['contact'].'/personal-data'],
        'POST api/v1/contacts/{contact}/erase' => ['POST', fn ($a) => '/api/v1/contacts/'.$a['contact'].'/erase', ['confirm' => true]],
        'GET api/v1/companies/{company}' => ['GET', fn ($a) => '/api/v1/companies/'.$a['company']],
        'PATCH api/v1/companies/{company}' => ['PATCH', fn ($a) => '/api/v1/companies/'.$a['company'], ['lock_version' => 1, 'city' => 'Taken']],
        'PATCH api/v1/pipelines/{pipeline}' => ['PATCH', fn ($a) => '/api/v1/pipelines/'.$a['pipeline'], ['lock_version' => 1, 'name' => 'Taken']],
        'DELETE api/v1/pipelines/{pipeline}' => ['DELETE', fn ($a) => '/api/v1/pipelines/'.$a['pipeline']],
        'PUT api/v1/pipelines/{pipeline}/stages' => ['PUT', fn ($a) => '/api/v1/pipelines/'.$a['pipeline'].'/stages', ['lock_version' => 1, 'stages' => [
            ['name' => 'A', 'kind' => 'open', 'probability' => 10], ['name' => 'W', 'kind' => 'won', 'probability' => 100], ['name' => 'L', 'kind' => 'lost', 'probability' => 0],
        ]]],
        'GET api/v1/deals/{deal}' => ['GET', fn ($a) => '/api/v1/deals/'.$a['deal']],
        'PATCH api/v1/deals/{deal}' => ['PATCH', fn ($a) => '/api/v1/deals/'.$a['deal'], ['lock_version' => 1, 'name' => 'Taken']],
        'POST api/v1/deals/{deal}/move' => ['POST', fn ($a) => '/api/v1/deals/'.$a['deal'].'/move', ['stage_id' => '01J00000000000000000000000']],
        'PATCH api/v1/tasks/{task}' => ['PATCH', fn ($a) => '/api/v1/tasks/'.$a['task'], ['done' => true]],
        'DELETE api/v1/tasks/{task}' => ['DELETE', fn ($a) => '/api/v1/tasks/'.$a['task']],
        'GET api/v1/tickets/{ticket}' => ['GET', fn ($a) => '/api/v1/tickets/'.$a['ticket']],
        'PATCH api/v1/tickets/{ticket}' => ['PATCH', fn ($a) => '/api/v1/tickets/'.$a['ticket'], ['lock_version' => 1, 'status' => 'Closed']],
        'GET api/v1/files/{file}' => ['GET', fn ($a) => '/api/v1/files/'.$a['file']],
        'POST api/v1/files/{file}/confirm' => ['POST', fn ($a) => '/api/v1/files/'.$a['file'].'/confirm'],
        'GET api/v1/files/{file}/download' => ['GET', fn ($a) => '/api/v1/files/'.$a['file'].'/download'],
        'DELETE api/v1/documents/{document}' => ['DELETE', fn ($a) => '/api/v1/documents/'.$a['document']],
        'GET api/v1/imports/{import}' => ['GET', fn ($a) => '/api/v1/imports/'.$a['import']],
        'POST api/v1/imports/{import}/preview' => ['POST', fn ($a) => '/api/v1/imports/'.$a['import'].'/preview', ['mapping' => ['Email' => 'email'], 'duplicate_policy' => 'skip']],
        'POST api/v1/imports/{import}/start' => ['POST', fn ($a) => '/api/v1/imports/'.$a['import'].'/start'],
        'POST api/v1/imports/{import}/undo' => ['POST', fn ($a) => '/api/v1/imports/'.$a['import'].'/undo'],
        'GET api/v1/imports/{import}/report' => ['GET', fn ($a) => '/api/v1/imports/'.$a['import'].'/report'],
        'GET api/v1/exports/{export}/download' => ['GET', fn ($a) => '/api/v1/exports/'.$a['export'].'/download'],
        'GET api/v1/bulk/{operation}' => ['GET', fn ($a) => '/api/v1/bulk/'.$a['bulk']],
        'POST api/v1/bulk/{operation}/undo' => ['POST', fn ($a) => '/api/v1/bulk/'.$a['bulk'].'/undo'],
        'PATCH api/v1/views/{view}' => ['PATCH', fn ($a) => '/api/v1/views/'.$a['view'], ['name' => 'Taken', 'query' => ['sort' => 'name']]],
        'DELETE api/v1/views/{view}' => ['DELETE', fn ($a) => '/api/v1/views/'.$a['view']],
        'PATCH api/v1/crm/assignment-rules/{rule}' => ['PATCH', fn ($a) => '/api/v1/crm/assignment-rules/'.$a['assignment_rule'], ['lock_version' => 1, 'name' => 'Taken', 'strategy' => 'round_robin', 'user_ids' => ['01J00000000000000000000000']]],
        'DELETE api/v1/crm/assignment-rules/{rule}' => ['DELETE', fn ($a) => '/api/v1/crm/assignment-rules/'.$a['assignment_rule']],
        'PATCH api/v1/crm/scoring-rules/{rule}' => ['PATCH', fn ($a) => '/api/v1/crm/scoring-rules/'.$a['scoring_rule'], ['lock_version' => 1, 'name' => 'Taken', 'field' => 'city', 'operator' => 'equals', 'value' => 'X', 'points' => 5]],
        'DELETE api/v1/crm/scoring-rules/{rule}' => ['DELETE', fn ($a) => '/api/v1/crm/scoring-rules/'.$a['scoring_rule']],
        'PATCH api/v1/crm/custom-fields/{field}' => ['PATCH', fn ($a) => '/api/v1/crm/custom-fields/'.$a['custom_field'], ['lock_version' => 1, 'label' => 'Taken']],
        'DELETE api/v1/crm/custom-fields/{field}' => ['DELETE', fn ($a) => '/api/v1/crm/custom-fields/'.$a['custom_field']],
    ];
}

/**
 * One of every CRM record in a business, made through the API by its Owner.
 *
 * Returned as a closure to run bound to the test case, whose helpers are protected.
 *
 * @return Closure(): array<string, string>
 */
function crmRecordsOf(object $owner, object $tenant): Closure
{
    return function () use ($owner, $tenant): array {
        $test = $this;
        $test->signIn($owner);
        $ids = [];
        $ids['company'] = $test->postJson('/api/v1/companies', ['name' => 'Alpha Mills'])->assertCreated()->json('data.id');
        $ids['contact'] = $test->postJson('/api/v1/contacts', ['first_name' => 'Asha', 'email' => 'asha@alpha.in', 'source' => 'Website', 'company_id' => $ids['company']])->assertCreated()->json('data.id');
        $ids['lead'] = $test->postJson('/api/v1/leads', ['first_name' => 'Lata', 'email' => 'lata@alpha.in', 'source' => 'Website'])->assertCreated()->json('data.id');
        $ids['deal'] = $test->postJson('/api/v1/deals', ['name' => 'Alpha order', 'value' => 1000, 'contact_id' => $ids['contact']])->assertCreated()->json('data.id');
        $ids['pipeline'] = $test->postJson('/api/v1/pipelines', ['name' => 'Exports'])->assertCreated()->json('data.id');
        $ids['task'] = $test->postJson('/api/v1/tasks', ['title' => 'Call', 'due_at' => now()->addDay()->toIso8601String(), 'contact_id' => $ids['contact']])->assertCreated()->json('data.id');
        $ids['ticket'] = $test->postJson('/api/v1/tickets', ['subject' => 'Help', 'contact_id' => $ids['contact']])->assertCreated()->json('data.id');
        $ids['view'] = $test->postJson('/api/v1/views', ['entity' => 'lead', 'name' => 'Mine', 'query' => ['sort' => 'name']])->assertCreated()->json('data.id');
        $ids['assignment_rule'] = $test->postJson('/api/v1/crm/assignment-rules', ['name' => 'All', 'strategy' => 'user', 'user_ids' => [$owner->ulid]])->assertCreated()->json('data.id');
        $ids['scoring_rule'] = $test->postJson('/api/v1/crm/scoring-rules', ['name' => 'Web', 'field' => 'source', 'operator' => 'equals', 'value' => 'Website', 'points' => 5])->assertCreated()->json('data.id');
        $ids['custom_field'] = $test->postJson('/api/v1/crm/custom-fields', ['entity' => 'lead', 'label' => 'Budget', 'type' => 'text'])->assertCreated()->json('data.id');

        foreach (['document' => ['quote.pdf', "%PDF-1.4\n%%EOF\n", 'document'], 'import' => ['leads.csv', "First name,Email\nA,a@b.in\n", 'import']] as $key => [$name, $bytes, $purpose]) {
            $file = $test->postJson('/api/v1/files', ['name' => $name, 'size' => strlen($bytes), 'mime' => 'text/plain', 'purpose' => $purpose])->assertCreated()->json('data.file');
            $path = app(Tenancy::class)->run($tenant, fn () => File::query()->where('ulid', $file['id'])->value('path'));
            Storage::disk('s3')->put($path, $bytes);
            $test->postJson("/api/v1/files/{$file['id']}/confirm")->assertOk();
            $ids[$key.'_file'] = $file['id'];
        }
        $ids['file'] = $ids['document_file'];
        $ids['document'] = $test->postJson('/api/v1/documents', ['subject' => 'contact', 'id' => $ids['contact'], 'file_ids' => [$ids['document_file']]])->assertCreated()->json('data.0.id');
        $ids['import'] = $test->postJson('/api/v1/imports', ['entity' => 'lead', 'file_id' => $ids['import_file']])->assertCreated()->json('data.id');
        $ids['export'] = $test->postJson('/api/v1/exports', ['entity' => 'contact', 'format' => 'csv'])->assertStatus(202)->json('data.id');
        $ids['bulk'] = $test->postJson('/api/v1/bulk', ['entity' => 'lead', 'action' => 'add_tag', 'ids' => [$ids['lead']], 'tag' => 'VIP'])->assertOk()->json('data.id');
        $test->newBrowser();

        return $ids;
    };
}

beforeEach(function () {
    config(['files.disk' => 's3', 'files.scan_required' => false]);
    Storage::fake('s3');
    Storage::disk('s3')->buildTemporaryUploadUrlsUsing(fn (string $path) => ['url' => "https://uploads.test/{$path}", 'headers' => []]);
    Storage::disk('s3')->buildTemporaryUrlsUsing(fn (string $path) => "https://downloads.test/{$path}");
    $this->a = $this->makeTenant('Business A');
    $this->b = $this->makeTenant('Business B');
    $ownerA = $this->makeMember($this->a, 'Owner');
    $this->recordsOfA = [
        'owner' => $ownerA,
        'user' => $this->makeMember($this->a, 'Sales rep'),
        'team' => app(Tenancy::class)->run($this->a, fn () => Team::query()->create(['name' => 'North'])),
        'invitation' => app(Tenancy::class)->run($this->a, fn () => Invitation::query()->create([
            'email' => 'x@example.in', 'role' => 'Sales rep', 'token_hash' => hash('sha256', Str::random()),
            'invited_by' => $ownerA->id, 'expires_at' => now()->addDay(),
        ])),
        'token' => (int) explode('|', $this->tokenFor($ownerA, $this->a))[0],
    ];
    $this->recordsOfA += crmRecordsOf($ownerA, $this->a)->call($this);
    $this->ownerB = $this->makeMember($this->b, 'Owner');
});

it('answers 404 for every record of another business', function (string $route) {
    [$method, $url] = crossTenantCases()[$route];
    $body = crossTenantCases()[$route][2] ?? [];
    $this->signIn($this->ownerB);

    assertProblem($this->json($method, $url($this->recordsOfA), $body), 404, 'resource.not_found');
})->with(array_keys(crossTenantCases()));

it('also answers 404 through an API token', function (string $route) {
    [$method, $url] = crossTenantCases()[$route];
    $body = crossTenantCases()[$route][2] ?? [];
    $token = $this->tokenFor($this->ownerB, $this->b);
    $this->asApiClient()->withToken($token);

    $response = $this->json($method, $url($this->recordsOfA), $body);
    // Token routes that need a browser refuse before looking anything up; neither leaks.
    expect($response->status())->toBeIn([403, 404])
        ->and($response->json('code'))->toBeIn(['resource.not_found', 'auth.session_required']);
})->with(array_keys(crossTenantCases()));

it('leaves the other business’s records untouched', function () {
    $this->signIn($this->ownerB);
    foreach (crossTenantCases() as $case) {
        $this->json($case[0], $case[1]($this->recordsOfA), $case[2] ?? []);
    }

    app(Tenancy::class)->run($this->a, function () {
        expect(Team::query()->where('name', 'North')->exists())->toBeTrue()
            ->and(Membership::query()->count())->toBe(2)
            ->and(Invitation::query()->whereNull('revoked_at')->count())->toBe(1)
            ->and(Lead::query()->count())->toBe(1)
            ->and(Contact::query()->whereNull('anonymised_at')->count())->toBe(1)
            ->and(Contact::query()->value('city'))->toBeNull()
            ->and(Deal::query()->value('name'))->toBe('Alpha order')
            ->and(Pipeline::query()->count())->toBe(3)
            ->and(Task::query()->whereNull('done_at')->count())->toBe(1)
            ->and(Ticket::query()->value('status'))->toBe('Open')
            ->and(Document::query()->count())->toBe(1)
            ->and(SavedView::query()->value('name'))->toBe('Mine')
            ->and(AssignmentRule::query()->count())->toBe(1)
            ->and(ScoringRule::query()->count())->toBe(1)
            ->and(CustomFieldDefinition::query()->value('label'))->toBe('Budget')
            ->and(Import::query()->value('status'))->toBe('uploaded')
            ->and(BulkOperation::query()->value('status'))->toBe('completed');
    });
});

it('lists only the current business’s data', function () {
    $this->signIn($this->ownerB);

    $this->getJson('/api/v1/users')->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/teams')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/invitations')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/api-tokens')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/tenant')->assertJsonPath('name', 'Business B');
    foreach (['leads', 'contacts', 'companies', 'deals', 'tasks', 'tickets'] as $list) {
        $this->getJson("/api/v1/{$list}")->assertOk()->assertJsonPath('meta.total', 0);
    }
    expect(collect($this->getJson('/api/v1/deals/board')->json('data.stages'))->sum('count'))->toBe(0)
        ->and($this->getJson('/api/v1/activities/feed')->json('data'))->toBe([])
        ->and($this->getJson('/api/v1/notifications')->json('data'))->toBe([])
        ->and($this->getJson('/api/v1/imports')->json('data'))->toBe([])
        ->and($this->getJson('/api/v1/exports')->json('data'))->toBe([])
        ->and($this->getJson('/api/v1/crm/tags')->json('data'))->toBe([])
        ->and($this->getJson('/api/v1/crm/custom-fields')->json('data'))->toBe([])
        ->and($this->getJson('/api/v1/crm/assignment-rules')->json('data'))->toBe([])
        ->and($this->getJson('/api/v1/crm/scoring-rules')->json('data'))->toBe([])
        ->and($this->getJson('/api/v1/views?entity=lead')->json('data'))->toBe([])
        ->and(collect($this->getJson('/api/v1/pipelines')->json('data'))->pluck('name')->all())->toBe(['Sales', 'Partnerships'])
        ->and($this->getJson('/api/v1/lookups/contact')->json('data'))->toBe([]);
    $events = collect($this->getJson('/api/v1/audit-events')->json('data'));
    expect($events->pluck('actor')->filter()->unique()->values()->all())->toBe([$this->ownerB->name]);
});

it('fails closed when code queries tenant data with no tenant set', function () {
    expect(fn () => Team::query()->count())->toThrow(MissingTenantContext::class)
        ->and(fn () => Team::query()->create(['name' => 'Orphan']))->toThrow(MissingTenantContext::class);
});

it('refuses to create a record for another tenant or move one across', function () {
    $tenancy = app(Tenancy::class);
    $tenancy->run($this->b, function () {
        $team = new Team(['name' => 'Sneaky']);
        $team->tenant_id = $this->a->id;
        expect(fn () => $team->save())->toThrow(MissingTenantContext::class);
    });

    $team = $tenancy->run($this->a, fn () => Team::query()->where('name', 'North')->firstOrFail());
    $tenancy->run($this->a, function () use ($team) {
        $team->tenant_id = $this->b->id;
        expect(fn () => $team->save())->toThrow(MissingTenantContext::class);
    });
});

it('runs queued jobs as the business they were dispatched from', function () {
    $key = 'tenant-job-'.Str::random(8);
    app(Tenancy::class)->run($this->a, function () use ($key): void {
        dispatch(new RecordTenantJob($key))->onConnection('redis')->onQueue('tenancy-test');
    });
    app(Tenancy::class)->set($this->b);

    Artisan::call('queue:work', ['connection' => 'redis', '--queue' => 'tenancy-test', '--once' => true, '--stop-when-empty' => true]);

    expect((string) Cache::store('redis')->pull($key))->toBe((string) $this->a->id)
        ->and(app(Tenancy::class)->id())->toBe($this->b->id);
});

it('covers every tenant route that takes a record id', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())
        // {type} and {entity} name a kind of record, not a record.
        ->filter(fn (Route $r) => in_array('tenant.app', $r->gatherMiddleware(), true) && str_contains(str_replace(['{type}', '{entity}'], '', $r->uri()), '{'))
        ->flatMap(fn (Route $r) => collect($r->methods())->reject(fn ($m) => $m === 'HEAD')->map(fn ($m) => $m.' '.$r->uri()))
        ->sort()->values()->all();

    expect($routes)->toBe(collect(array_keys(crossTenantCases()))->sort()->values()->all());
});
