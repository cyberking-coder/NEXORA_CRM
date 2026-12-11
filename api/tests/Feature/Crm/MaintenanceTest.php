<?php

declare(strict_types=1);

use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\Deal;
use App\Modules\Crm\Models\File;
use App\Modules\Crm\Models\Lead;
use App\Modules\Tenancy\Support\Tenancy;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->tenant = $this->makeTenant();
    $this->owner = $this->makeMember($this->tenant, 'Owner');
    $this->rep = $this->makeMember($this->tenant, 'Sales rep');
    $this->rep2 = $this->makeMember($this->tenant, 'Sales rep');
});

it('passes an uncontacted lead to the next person after the rule’s wait', function () {
    $this->signIn($this->owner);
    $this->postJson('/api/v1/crm/assignment-rules', ['name' => 'All', 'strategy' => 'round_robin', 'user_ids' => [$this->rep->ulid, $this->rep2->ulid], 'reassign_after_minutes' => 30])->assertCreated();
    $lead = $this->postJson('/api/v1/leads', ['first_name' => 'Slow', 'email' => 's@x.in', 'source' => 'Website'])->assertCreated()->json('data');
    $first = $lead['owner']['id'];

    $this->artisan('crm:maintain reassign')->assertSuccessful();
    expect($this->getJson("/api/v1/leads/{$lead['id']}")->json('data.owner.id'))->toBe($first);

    // Tenancy is a scoped service: resolve it after the command, not before.
    app(Tenancy::class)->run($this->tenant, fn () => Lead::query()->where('ulid', $lead['id'])->update(['assigned_at' => now()->subMinutes(31)]));
    $this->artisan('crm:maintain reassign')->expectsOutput('reassign: 1')->assertSuccessful();

    $now = $this->getJson("/api/v1/leads/{$lead['id']}")->json('data.owner.id');
    expect($now)->not->toBe($first)->toBeIn([$this->rep->ulid, $this->rep2->ulid]);
});

it('rescores open leads for every business', function () {
    $this->signIn($this->owner);
    $this->postJson('/api/v1/crm/scoring-rules', ['name' => 'Web', 'field' => 'source', 'operator' => 'equals', 'value' => 'Website', 'points' => 30])->assertCreated();
    $lead = $this->postJson('/api/v1/leads', ['first_name' => 'S', 'email' => 's@x.in', 'source' => 'Website'])->json('data');
    app(Tenancy::class)->run($this->tenant, fn () => Lead::query()->where('ulid', $lead['id'])->update(['score' => 0]));

    $this->artisan('crm:maintain rescore')->assertSuccessful();

    expect($this->getJson("/api/v1/leads/{$lead['id']}")->json('data.score'))->toBe(30);
});

it('empties the bin after 30 days, keeping deal history and recent deletions', function () {
    config(['files.disk' => 's3']);
    Storage::fake('s3');
    $this->signIn($this->owner);
    $old = $this->postJson('/api/v1/contacts', ['first_name' => 'Old', 'email' => 'o@x.in', 'source' => 'Website'])->json('data');
    $recent = $this->postJson('/api/v1/contacts', ['first_name' => 'Recent', 'email' => 'r@x.in', 'source' => 'Website'])->json('data');
    $deal = $this->postJson('/api/v1/deals', ['name' => 'Stays', 'value' => 1, 'contact_id' => $old['id']])->assertCreated()->json('data');
    $this->postJson('/api/v1/contacts/delete', ['ids' => [$old['id'], $recent['id']]])->assertOk();

    app(Tenancy::class)->run($this->tenant, function () use ($old) {
        Contact::withTrashed()->where('ulid', $old['id'])->update(['deleted_at' => now()->subDays(31)]);
        File::query()->create(['purpose' => 'document', 'disk' => 's3', 'path' => 'tenants/x/document/stale.pdf', 'name' => 'stale.pdf', 'declared_mime' => 'application/pdf', 'size' => 3, 'status' => 'pending', 'expires_at' => now()->subHour()]);
        Storage::disk('s3')->put('tenants/x/document/stale.pdf', 'abc');
    });

    $this->artisan('crm:maintain purge')->assertSuccessful();

    app(Tenancy::class)->run($this->tenant, function () use ($old, $recent, $deal) {
        expect(Contact::withTrashed()->where('ulid', $old['id'])->exists())->toBeFalse()
            ->and(Contact::withTrashed()->where('ulid', $recent['id'])->exists())->toBeTrue()
            ->and(Deal::query()->where('ulid', $deal['id'])->value('contact_id'))->toBeNull()
            ->and(Activity::query()->whereNotNull('deal_id')->count())->toBeGreaterThan(0)
            ->and(File::query()->where('name', 'stale.pdf')->exists())->toBeFalse();
    });
    Storage::disk('s3')->assertMissing('tenants/x/document/stale.pdf');
});

it('refuses an unknown task and is on the schedule', function () {
    $this->artisan('crm:maintain dance')->assertExitCode(2);

    $commands = collect(app(Schedule::class)->events())->map(fn ($e) => (string) $e->command)->implode("\n");
    expect($commands)->toContain('crm:maintain reassign')->toContain('crm:maintain rescore')->toContain('crm:maintain purge');
});
