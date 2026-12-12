<?php

declare(strict_types=1);

/*
| CRM load check (spec §16: p95 < 300 ms for list/detail at 100k contacts per tenant;
| dashboard < 500 ms).
|
|   php scripts/perf/crm-load.php seed      # once: a "Load Test Co" business with 100k contacts
|   php scripts/perf/crm-load.php measure   # times the API, in process, with a real API token
|   php scripts/perf/crm-load.php drop      # removes that business again
|
| Development and staging only: it refuses to run in production. It writes only to the
| business it creates. Timings are in process (no web server or network), so they measure the
| application and the database, which is what the target is about.
*/

use App\Modules\Crm\Support\Pipelines;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\Roles;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\Tenancy;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();

if ($app->isProduction()) {
    fwrite(STDERR, "Refusing to run in production.\n");
    exit(1);
}

const NAME = 'Load Test Co';
const CONTACTS = 100_000;
const COMPANIES = 10_000;
const LEADS = 20_000;
const DEALS = 10_000;
const ACTIVITIES = 200_000;
const REPS = 20;

$command = $argv[1] ?? 'measure';
$tenancy = app(Tenancy::class);

function loadTenant(): ?Tenant
{
    return Tenant::query()->where('name', NAME)->first();
}

/** @param list<array<string, mixed>> $rows */
function insertChunks(string $table, array $rows): void
{
    foreach (array_chunk($rows, 2000) as $chunk) {
        DB::table($table)->insert($chunk);
    }
}

if ($command === 'drop') {
    $tenant = loadTenant();
    if ($tenant !== null) {
        $userIds = DB::table('memberships')->where('tenant_id', $tenant->id)->pluck('user_id');
        $tenant->delete(); // tenant rows cascade
        User::query()->whereIn('id', $userIds)->where('email', 'like', '%@load.nexora.test')->forceDelete();
    }
    echo "Dropped.\n";
    exit(0);
}

if ($command === 'seed') {
    if (loadTenant() !== null) {
        echo "Already seeded. Run drop first to start again.\n";
        exit(0);
    }
    $tenant = Tenant::query()->create(['name' => NAME, 'plan_id' => Plan::query()->where('code', Plan::TRIAL)->value('id'), 'status' => 'active']);
    $people = [];
    foreach (['viewer' => 'Read-only', 'rep' => 'Sales rep'] + array_fill_keys(array_map(fn ($i) => "rep{$i}", range(1, REPS)), 'Sales rep') as $key => $role) {
        $user = User::query()->create(['name' => Str::headline($key), 'email' => "{$key}@load.nexora.test", 'password' => Hash::make(Str::random(32)), 'email_verified_at' => now()]);
        $tenancy->run($tenant, fn () => Membership::query()->create(['user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]));
        app(Roles::class)->assign($user, $tenant, $role);
        $people[$key] = $user->id;
    }
    $owners = array_values($people);
    $first = ['Aarav', 'Vivaan', 'Aditya', 'Ananya', 'Diya', 'Ishaan', 'Kavya', 'Rohan', 'Saanvi', 'Arjun', 'Meera', 'Kabir', 'Priya', 'Rahul', 'Sneha', 'Vikram', 'Neha', 'Amit', 'Pooja', 'Suresh'];
    $last = ['Sharma', 'Verma', 'Iyer', 'Reddy', 'Nair', 'Patel', 'Mehta', 'Gupta', 'Singh', 'Das', 'Rao', 'Kulkarni', 'Joshi', 'Banerjee', 'Menon', 'Chopra', 'Agarwal', 'Pillai', 'Shah', 'Khan'];
    $cities = ['Mumbai', 'Pune', 'Delhi', 'Bengaluru', 'Chennai', 'Hyderabad', 'Kolkata', 'Ahmedabad', 'Jaipur', 'Indore'];
    $now = now();
    $stamp = fn (int $i) => $now->copy()->subMinutes($i * 3)->format('Y-m-d H:i:s.u');

    $tenancy->run($tenant, function () use ($tenant, $owners, $first, $last, $cities, $stamp) {
        echo 'companies… ';
        $rows = [];
        for ($i = 1; $i <= COMPANIES; $i++) {
            $rows[] = ['ulid' => strtolower((string) Str::ulid()), 'tenant_id' => $tenant->id, 'name' => $last[$i % 20].' '.['Traders', 'Exports', 'Foods', 'Textiles', 'Tech'][$i % 5]." {$i}", 'city' => $cities[$i % 10], 'owner_id' => $owners[$i % count($owners)], 'created_at' => $stamp($i), 'updated_at' => $stamp($i)];
        }
        insertChunks('companies', $rows);
        $companyIds = DB::table('companies')->where('tenant_id', $tenant->id)->pluck('id')->all();

        echo 'contacts… ';
        for ($block = 0; $block < CONTACTS; $block += 10_000) {
            $rows = [];
            for ($i = $block + 1; $i <= $block + 10_000; $i++) {
                $f = $first[$i % 20];
                $l = $last[intdiv($i, 20) % 20];
                $rows[] = [
                    'ulid' => strtolower((string) Str::ulid()), 'tenant_id' => $tenant->id, 'company_id' => $i % 3 === 0 ? $companyIds[$i % count($companyIds)] : null,
                    'first_name' => $f, 'last_name' => $l, 'name' => "{$f} {$l}", 'email' => strtolower("{$f}.{$l}.{$i}@example.in"), 'phone' => '+9198'.str_pad((string) $i, 8, '0', STR_PAD_LEFT),
                    'city' => $cities[$i % 10], 'source' => ['Website', 'Referral', 'Meta ads', 'IndiaMART'][$i % 4], 'status' => ['New', 'Contacted', 'Qualified', 'Customer'][$i % 4],
                    'owner_id' => $owners[$i % count($owners)], 'last_activity_at' => $stamp($i), 'created_at' => $stamp($i), 'updated_at' => $stamp($i),
                ];
            }
            insertChunks('contacts', $rows);
        }
        $contactIds = DB::table('contacts')->where('tenant_id', $tenant->id)->orderBy('id')->limit(20_000)->pluck('id')->all();

        echo 'leads… ';
        $rows = [];
        for ($i = 1; $i <= LEADS; $i++) {
            $f = $first[($i + 7) % 20];
            $l = $last[$i % 20];
            $rows[] = [
                'ulid' => strtolower((string) Str::ulid()), 'tenant_id' => $tenant->id, 'first_name' => $f, 'last_name' => $l, 'name' => "{$f} {$l}",
                'email' => strtolower("lead.{$i}@example.in"), 'source' => ['Website', 'Webinar', 'Google ads', 'WhatsApp'][$i % 4], 'status' => ['New', 'Attempted', 'Contacted', 'Qualified'][$i % 4],
                'score' => $i % 100, 'score_band' => ['Cold', 'Warm', 'Hot'][$i % 3], 'owner_id' => $owners[$i % count($owners)], 'city' => $cities[$i % 10],
                'created_at' => $stamp($i), 'updated_at' => $stamp($i),
            ];
        }
        insertChunks('leads', $rows);

        echo 'deals… ';
        $pipeline = Pipelines::default();
        $open = $pipeline->stages->where('kind', 'open')->values();
        $rows = [];
        for ($i = 1; $i <= DEALS; $i++) {
            $stage = $open[$i % $open->count()];
            $rows[] = [
                'ulid' => strtolower((string) Str::ulid()), 'tenant_id' => $tenant->id, 'pipeline_id' => $pipeline->id, 'stage_id' => $stage->id, 'name' => "Order {$i}",
                'value' => ($i % 50 + 1) * 10_000, 'contact_id' => $contactIds[$i % count($contactIds)], 'owner_id' => $owners[$i % count($owners)],
                'position' => $i * 1024, 'close_date' => now()->addDays($i % 90)->toDateString(), 'stage_entered_at' => $stamp($i), 'created_at' => $stamp($i), 'updated_at' => $stamp($i),
            ];
        }
        insertChunks('deals', $rows);

        echo 'activities… ';
        for ($block = 0; $block < ACTIVITIES; $block += 20_000) {
            $rows = [];
            for ($i = $block + 1; $i <= $block + 20_000; $i++) {
                $rows[] = [
                    'ulid' => strtolower((string) Str::ulid()), 'tenant_id' => $tenant->id, 'type' => ['call', 'email', 'note', 'whatsapp'][$i % 4], 'title' => 'Logged',
                    'actor_id' => $owners[$i % count($owners)], 'contact_id' => $contactIds[$i % count($contactIds)], 'occurred_at' => $stamp($i % 50_000), 'created_at' => $stamp($i % 50_000), 'updated_at' => $stamp($i % 50_000),
                ];
            }
            insertChunks('activities', $rows);
        }
    });
    DB::statement('ANALYZE TABLE contacts, companies, leads, deals, activities');
    echo "done.\n";
    exit(0);
}

// ── measure ─────────────────────────────────────────────────────────────────────────────
$tenant = loadTenant() ?? exit("Seed first: php scripts/perf/crm-load.php seed\n");
$tokens = [];
foreach (['viewer', 'rep'] as $key) {
    $user = User::query()->where('email', "{$key}@load.nexora.test")->firstOrFail();
    $plain = 'nxr_'.Str::random(40);
    $user->tokens()->where('name', 'load-check')->delete();
    $token = $user->tokens()->create([
        'name' => 'load-check', 'token' => hash('sha256', $plain), 'tenant_id' => $tenant->id, 'expires_at' => now()->addHour(),
        'abilities' => app(Roles::class)->permissionsOf(app(Roles::class)->roleIn($user, $tenant->id)),
    ]);
    $tokens[$key] = $token->getKey().'|'.$plain;
}
[$contactUlid, $busyUlid] = $tenancy->run($tenant, fn () => [
    DB::table('contacts')->where('tenant_id', $tenant->id)->orderByDesc('id')->value('ulid'),
    DB::table('contacts')->where('tenant_id', $tenant->id)->orderBy('id')->value('ulid'),
]);
$dealUlid = DB::table('deals')->where('tenant_id', $tenant->id)->value('ulid');
$range = http_build_query(['start' => now()->subDays(30)->toIso8601String(), 'end' => now()->toIso8601String(), 'prev_start' => now()->subDays(60)->toIso8601String(), 'prev_end' => now()->subDays(30)->toIso8601String()]);

$checks = [
    // [label, who, url, target ms]
    ['contacts list', 'viewer', '/api/v1/contacts', 300],
    ['contacts list, page 200', 'viewer', '/api/v1/contacts?page=200', 300],
    ['contacts filtered + sorted', 'viewer', '/api/v1/contacts?filter[status]=Customer&filter[city]=Pune&sort=-last_activity_at', 300],
    ['contacts search "sharma"', 'viewer', '/api/v1/contacts?q=sharma', 300],
    ['contacts list (rep, own)', 'rep', '/api/v1/contacts', 300],
    ['contact detail', 'viewer', "/api/v1/contacts/{$contactUlid}", 300],
    ['contact timeline (busy)', 'viewer', "/api/v1/activities?subject=contact&id={$busyUlid}", 300],
    ['contacts sorted by company', 'viewer', '/api/v1/contacts?sort=company', 300],
    ['contacts sorted by owner', 'viewer', '/api/v1/contacts?sort=-owner', 300],
    ['contacts facets', 'viewer', '/api/v1/contacts/facets', 300],
    ['companies list (with stats)', 'viewer', '/api/v1/companies', 300],
    ['companies by pipeline value', 'viewer', '/api/v1/companies?sort=-pipeline_value', 300],
    ['companies by contacts', 'viewer', '/api/v1/companies?sort=-contacts', 300],
    ['leads list', 'viewer', '/api/v1/leads?sort=-score', 300],
    ['deals board', 'viewer', '/api/v1/deals/board', 300],
    ['deals list', 'viewer', '/api/v1/deals', 300],
    ['deal detail', 'viewer', "/api/v1/deals/{$dealUlid}", 300],
    ['global search', 'viewer', '/api/v1/search?q=mehta', 300],
    ['activity feed', 'viewer', '/api/v1/activities/feed', 300],
    ['activity feed (rep, own)', 'rep', '/api/v1/activities/feed', 300],
    ['dashboard (rep, own)', 'rep', "/api/v1/dashboard?{$range}", 500],
    ['dashboard', 'viewer', "/api/v1/dashboard?{$range}", 500],
];

$http = $app->make(HttpKernel::class);
$runs = (int) ($argv[2] ?? 40);
$failed = false;
printf("%-32s %8s %8s %8s  %s\n", 'endpoint', 'p50 ms', 'p95 ms', 'target', 'result');
foreach ($checks as [$label, $who, $url, $target]) {
    $times = [];
    for ($i = 0; $i < $runs + 3; $i++) {
        $request = Request::create($url, 'GET', server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$tokens[$who], 'REMOTE_ADDR' => '127.0.0.1']);
        $t = hrtime(true);
        $response = $http->handle($request);
        $ms = (hrtime(true) - $t) / 1e6;
        $http->terminate($request, $response);
        $app->forgetScopedInstances();
        Auth::forgetGuards();
        if ($response->getStatusCode() !== 200) {
            printf("%-32s HTTP %d: %s\n", $label, $response->getStatusCode(), substr((string) $response->getContent(), 0, 200));
            $failed = true;

            continue 2;
        }
        if ($i >= 3) { // the first runs warm caches
            $times[] = $ms;
        }
    }
    sort($times);
    $p = fn (float $q) => $times[(int) floor($q * (count($times) - 1))];
    $ok = $p(0.95) < $target;
    $failed = $failed || ! $ok;
    printf("%-32s %8.1f %8.1f %8d  %s\n", $label, $p(0.5), $p(0.95), $target, $ok ? 'ok' : 'SLOW');
}
exit($failed ? 1 : 0);
