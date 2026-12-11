<?php

declare(strict_types=1);

use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Exceptions\MissingTenantContext;
use App\Modules\Tenancy\Models\Team;
use App\Modules\Tenancy\Support\Tenancy;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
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
    ];
}

beforeEach(function () {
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
            ->and(Invitation::query()->whereNull('revoked_at')->count())->toBe(1);
    });
});

it('lists only the current business’s data', function () {
    $this->signIn($this->ownerB);

    $this->getJson('/api/v1/users')->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/teams')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/invitations')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/api-tokens')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/tenant')->assertJsonPath('name', 'Business B');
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
        ->filter(fn (Route $r) => in_array('tenant.app', $r->gatherMiddleware(), true) && str_contains($r->uri(), '{'))
        ->flatMap(fn (Route $r) => collect($r->methods())->reject(fn ($m) => $m === 'HEAD')->map(fn ($m) => $m.' '.$r->uri()))
        ->sort()->values()->all();

    expect($routes)->toBe(collect(array_keys(crossTenantCases()))->sort()->values()->all());
});
