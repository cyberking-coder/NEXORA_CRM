<?php

declare(strict_types=1);

use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Contact;
use App\Modules\Tenancy\Support\Tenancy;

beforeEach(function () {
    $this->tenant = $this->makeTenant();
    $this->owner = $this->makeMember($this->tenant, 'Owner');
    $this->rep = $this->makeMember($this->tenant, 'Sales rep', attributes: ['name' => 'Priya Rep']);
});

function newContact(array $overrides = []): array
{
    return array_merge(['first_name' => 'Anita', 'last_name' => 'Desai', 'email' => 'anita@desai.in', 'phone' => '+91 99887 66554', 'source' => 'Referral', 'city' => 'Pune'], $overrides);
}

it('creates, shows, updates and lists contacts', function () {
    $this->signIn($this->rep);
    $company = $this->postJson('/api/v1/companies', ['name' => 'Desai Exports', 'gstin' => '27AAPFD1234C1Z5', 'city' => 'Pune'])->assertCreated()->json('data');

    $contact = $this->postJson('/api/v1/contacts', newContact(['company_id' => $company['id'], 'tags' => ['VIP', 'Pune']]))->assertCreated()->json('data');
    expect($contact['company']['name'])->toBe('Desai Exports')
        ->and($contact['tags'])->toBe(['Pune', 'VIP'])
        ->and($contact['owner']['id'])->toBe($this->rep->ulid);

    $this->getJson("/api/v1/contacts/{$contact['id']}")->assertOk()
        ->assertJsonStructure(['data' => ['deals', 'activities', 'documents', 'tickets', 'followers', 'invoices', 'custom_fields']]);
    $this->patchJson("/api/v1/contacts/{$contact['id']}", ['lock_version' => $contact['lock_version'], 'status' => 'Qualified'])
        ->assertOk()->assertJsonPath('data.status', 'Qualified');
    $this->getJson('/api/v1/contacts?filter[status]=Qualified&filter[tag]=VIP')->assertOk()->assertJsonPath('meta.total', 1);
    $this->getJson("/api/v1/companies/{$company['id']}")->assertOk()->assertJsonPath('data.stats.contacts', 1)->assertJsonPath('data.contacts.0.id', $contact['id']);
});

it('refuses a company with a malformed or repeated GSTIN', function () {
    $this->signIn($this->owner);
    $this->postJson('/api/v1/companies', ['name' => 'A', 'gstin' => '27AAPFD1234C1Z5'])->assertCreated()->assertJsonPath('data.state_code', '27');

    assertProblem($this->postJson('/api/v1/companies', ['name' => 'B', 'gstin' => '27AAPFD1234C1Z5']), 422, 'validation.failed');
    assertProblem($this->postJson('/api/v1/companies', ['name' => 'C', 'gstin' => 'NOT-A-GSTIN']), 422, 'validation.failed');
});

it('follows and unfollows a contact', function () {
    $this->signIn($this->rep);
    $id = $this->postJson('/api/v1/contacts', newContact())->json('data.id');

    $this->putJson("/api/v1/contacts/{$id}/follow")->assertOk()->assertJsonPath('data.following', true);
    $this->getJson("/api/v1/contacts/{$id}")->assertJsonPath('data.following', true)->assertJsonPath('data.followers.0.id', $this->rep->ulid);
    $this->deleteJson("/api/v1/contacts/{$id}/follow")->assertOk()->assertJsonPath('data.following', false);
});

it('merges two contacts, moving their history', function () {
    $this->signIn($this->owner);
    $a = $this->postJson('/api/v1/contacts', newContact(['phone' => null]))->json('data');
    $b = $this->postJson('/api/v1/contacts', newContact(['email' => 'other@desai.in', 'job_title' => 'Director']))->json('data');
    $this->postJson('/api/v1/activities', ['subject' => 'contact', 'id' => $b['id'], 'type' => 'note', 'body' => 'Met at expo'])->assertCreated();

    $this->postJson("/api/v1/contacts/{$a['id']}/merge", ['duplicate_id' => $b['id']])->assertOk()
        ->assertJsonPath('data.phone', '+919988766554')
        ->assertJsonPath('data.job_title', 'Director');
    expect(collect($this->getJson("/api/v1/contacts/{$a['id']}")->json('data.activities'))->pluck('body'))->toContain('Met at expo');
    assertProblem($this->getJson("/api/v1/contacts/{$b['id']}"), 404, 'resource.not_found');
});

it('exports and erases a person’s data under the DPDP Act', function () {
    $this->signIn($this->owner);
    $c = $this->postJson('/api/v1/contacts', newContact())->json('data');
    $this->postJson('/api/v1/activities', ['subject' => 'contact', 'id' => $c['id'], 'type' => 'note', 'body' => 'Prefers WhatsApp'])->assertCreated();

    $export = $this->getJson("/api/v1/contacts/{$c['id']}/personal-data")->assertOk()->assertJsonPath('data.contact.email', 'anita@desai.in');
    expect(collect($export->json('data.activities'))->pluck('body'))->toContain('Prefers WhatsApp');

    assertProblem($this->postJson("/api/v1/contacts/{$c['id']}/erase", []), 422, 'validation.failed');
    $this->postJson("/api/v1/contacts/{$c['id']}/erase", ['confirm' => true])->assertOk()
        ->assertJsonPath('data.email', null)
        ->assertJsonPath('data.phone', null)
        ->assertJsonPath('data.anonymised', true);
    app(Tenancy::class)->run($this->tenant, function () {
        expect(Activity::query()->whereNotNull('body')->where('body', 'like', '%WhatsApp%')->exists())->toBeFalse()
            ->and(Contact::query()->where('email', 'anita@desai.in')->exists())->toBeFalse();
    });
    assertProblem($this->patchJson("/api/v1/contacts/{$c['id']}", ['lock_version' => 9, 'city' => 'X']), 409, 'contact.anonymised');
});

it('deletes contacts to the bin and restores them', function () {
    $this->signIn($this->owner);
    $id = $this->postJson('/api/v1/contacts', newContact())->json('data.id');

    $this->postJson('/api/v1/contacts/delete', ['ids' => [$id]])->assertOk();
    assertProblem($this->getJson("/api/v1/contacts/{$id}"), 404, 'resource.not_found');
    $this->postJson('/api/v1/contacts/restore', ['ids' => [$id]])->assertOk()->assertJsonPath('data.restored.0', $id);
    $this->getJson("/api/v1/contacts/{$id}")->assertOk();
});

it('lets a sales rep see only contacts they own', function () {
    $this->signIn($this->owner);
    $theirs = $this->postJson('/api/v1/contacts', newContact())->json('data.id');
    $mine = $this->postJson('/api/v1/contacts', newContact(['email' => 'r@x.in', 'phone' => null, 'owner_id' => $this->rep->ulid]))->json('data.id');
    $this->newBrowser()->signIn($this->rep);

    $this->getJson('/api/v1/contacts')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $mine);
    assertProblem($this->getJson("/api/v1/contacts/{$theirs}"), 404, 'resource.not_found');
    assertProblem($this->postJson('/api/v1/contacts/delete', ['ids' => [$theirs]]), 403, 'auth.forbidden');
});

it('denies contact changes to read-only members', function () {
    $readOnly = $this->makeMember($this->tenant, 'Read-only');
    $this->signIn($this->owner);
    $id = $this->postJson('/api/v1/contacts', newContact())->json('data.id');
    $this->newBrowser()->signIn($readOnly);

    $this->getJson("/api/v1/contacts/{$id}")->assertOk();
    assertProblem($this->patchJson("/api/v1/contacts/{$id}", ['lock_version' => 1, 'city' => 'X']), 403, 'auth.forbidden');
    assertProblem($this->postJson('/api/v1/companies', ['name' => 'X']), 403, 'auth.forbidden');
});

it('validates contact input', function () {
    $this->signIn($this->owner);
    $response = $this->postJson('/api/v1/contacts', ['email' => 'not-an-email', 'source' => 'Website', 'company_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV']);

    assertProblem($response, 422, 'validation.failed');
    expect($response->json('errors'))->toHaveKeys(['first_name', 'email']);
});

it('offers filter facets and view counts for the contacts the viewer can see', function () {
    $this->signIn($this->owner);
    $company = $this->postJson('/api/v1/companies', ['name' => 'Kapoor Steel'])->json('data');
    $this->postJson('/api/v1/contacts', newContact(['email' => 'a@k.in', 'phone' => null, 'city' => 'Pune', 'tags' => ['Hot'], 'company_id' => $company['id']]))->assertCreated();
    $this->postJson('/api/v1/contacts', newContact(['email' => 'b@k.in', 'phone' => null, 'city' => 'Nagpur', 'owner_id' => $this->rep->ulid]))->assertCreated();

    $facets = $this->getJson('/api/v1/contacts/facets')->assertOk()->json('data');

    expect($facets['tags'])->toBe(['Hot'])
        ->and($facets['cities'])->toBe(['Nagpur', 'Pune'])
        ->and($facets['companies'][0]['name'])->toBe('Kapoor Steel')
        ->and($facets['counts'])->toBe(['all' => 2, 'mine' => 1, 'new' => 2, 'hot' => 1]);

    $this->newBrowser()->signIn($this->rep);
    expect($this->getJson('/api/v1/contacts/facets')->json('data.counts.all'))->toBe(1);
});

it('filters contacts by last-activity bucket', function () {
    $this->signIn($this->owner);
    $recent = $this->postJson('/api/v1/contacts', newContact(['email' => 'r@x.in', 'phone' => null]))->json('data');
    $old = $this->postJson('/api/v1/contacts', newContact(['email' => 'o@x.in', 'phone' => null]))->json('data');
    $none = $this->postJson('/api/v1/contacts', newContact(['email' => 'n@x.in', 'phone' => null]))->json('data');
    app(Tenancy::class)->run($this->tenant, function () use ($recent, $old, $none) {
        Contact::query()->where('ulid', $recent['id'])->update(['last_activity_at' => now()->subHours(2)]);
        Contact::query()->where('ulid', $old['id'])->update(['last_activity_at' => now()->subDays(45)]);
        Contact::query()->where('ulid', $none['id'])->update(['last_activity_at' => null]);
    });

    $ids = fn (string $f) => collect($this->getJson("/api/v1/contacts?filter[activity]={$f}")->json('data'))->pluck('id')->sort()->values()->all();

    expect($ids('today'))->toBe([$recent['id']])
        ->and($ids('older'))->toBe([$old['id']])
        ->and($ids('none'))->toBe([$none['id']])
        ->and($ids('today,none'))->toBe(collect([$recent['id'], $none['id']])->sort()->values()->all());
});

it('sorts contacts by company name and by owner name', function () {
    $this->owner->forceFill(['name' => 'Zara Owner'])->save();
    $this->signIn($this->owner);
    $beta = $this->postJson('/api/v1/companies', ['name' => 'Beta Mills'])->json('data');
    $alpha = $this->postJson('/api/v1/companies', ['name' => 'Alpha Steel'])->json('data');
    $b = $this->postJson('/api/v1/contacts', newContact(['email' => 'b@x.in', 'phone' => null, 'company_id' => $beta['id']]))->json('data');
    $a = $this->postJson('/api/v1/contacts', newContact(['email' => 'a@x.in', 'phone' => null, 'company_id' => $alpha['id'], 'owner_id' => $this->rep->ulid]))->json('data');

    $ids = fn (string $sort) => collect($this->getJson("/api/v1/contacts?sort={$sort}")->assertOk()->json('data'))->pluck('id')->all();

    expect($ids('company'))->toBe([$a['id'], $b['id']])
        ->and($ids('-company'))->toBe([$b['id'], $a['id']])
        // Priya Rep before Zara Owner.
        ->and($ids('owner'))->toBe([$a['id'], $b['id']])
        ->and($ids('-owner'))->toBe([$b['id'], $a['id']]);
});

it('pages owner and company sorts across group boundaries exactly like a full sort', function () {
    $this->owner->forceFill(['name' => 'Zara Owner'])->save();
    $this->signIn($this->owner);
    $tenancy = app(Tenancy::class);
    $companies = $tenancy->run($this->tenant, fn () => collect(['Gamma' => 3, 'Alpha' => 7, 'Beta' => 9, '' => 5])->map(fn (int $n, string $name) => [
        'id' => $name === '' ? null : Company::query()->create(['name' => $name, 'owner_id' => $this->owner->id])->id, 'n' => $n,
    ]));
    $i = 0;
    $tenancy->run($this->tenant, function () use ($companies, &$i) {
        foreach ($companies as $company) {
            for ($k = 0; $k < $company['n']; $k++, $i++) {
                Contact::query()->create(['first_name' => "P{$i}", 'source' => 'Website', 'status' => $i % 3 ? 'New' : 'Customer', 'company_id' => $company['id'], 'owner_id' => $i % 2 ? $this->rep->id : $this->owner->id]);
            }
        }
    });
    $all = $tenancy->run($this->tenant, fn () => Contact::query()->with('company')->get());
    $ownerName = fn (Contact $c) => $c->owner_id === $this->rep->id ? 'Priya Rep' : 'Zara Owner';

    foreach (['company' => fn (Contact $c) => $c->company?->name, 'owner' => $ownerName] as $sort => $key) {
        foreach (['' => null, 'filter[status]=New&' => 'New'] as $filter => $status) {
            $rows = $all->filter(fn (Contact $c) => $status === null || $c->status === $status);
            foreach (['asc', 'desc'] as $direction) {
                // NULL first ascending (as SQL sorts it), then by name; ties by id in the same direction.
                $expected = $rows->sort(function (Contact $a, Contact $b) use ($key, $direction) {
                    $cmp = [$key($a) === null ? 0 : 1, (string) $key($a), $a->id] <=> [$key($b) === null ? 0 : 1, (string) $key($b), $b->id];

                    return $direction === 'asc' ? $cmp : -$cmp;
                })->pluck('ulid')->values()->all();
                $got = [];
                $param = ($direction === 'desc' ? '-' : '').$sort;
                for ($page = 1; $page <= 3; $page++) {
                    $response = $this->getJson("/api/v1/contacts?{$filter}sort={$param}&per_page=10&page={$page}")->assertOk();
                    expect($response->json('meta.total'))->toBe(count($expected));
                    array_push($got, ...collect($response->json('data'))->pluck('id')->all());
                }
                expect($got)->toBe($expected);
            }
        }
    }
});

it('sorts companies by their figures and shows one by id', function () {
    $this->signIn($this->owner);
    $few = $this->postJson('/api/v1/companies', ['name' => 'Few Contacts'])->json('data');
    $many = $this->postJson('/api/v1/companies', ['name' => 'Many Contacts'])->json('data');
    foreach (['m1@x.in', 'm2@x.in'] as $email) {
        $this->postJson('/api/v1/contacts', newContact(['email' => $email, 'phone' => null, 'company_id' => $many['id']]))->assertCreated();
    }
    $this->postJson('/api/v1/contacts', newContact(['email' => 'f@x.in', 'phone' => null, 'company_id' => $few['id']]))->assertCreated();

    $names = fn (string $query) => collect($this->getJson("/api/v1/companies?{$query}")->assertOk()->json('data'))->pluck('name')->all();

    expect($names('sort=-contacts'))->toBe(['Many Contacts', 'Few Contacts'])
        ->and($names('sort=contacts'))->toBe(['Few Contacts', 'Many Contacts'])
        ->and($names('sort=-pipeline_value'))->toHaveCount(2)
        ->and($names("filter[id]={$few['id']}"))->toBe(['Few Contacts']);
});

it('looks up one record by id for a form opened with it', function () {
    $this->signIn($this->owner);
    $first = $this->postJson('/api/v1/contacts', newContact(['email' => 'one@x.in', 'phone' => null]))->json('data');
    $this->postJson('/api/v1/contacts', newContact(['email' => 'two@x.in', 'phone' => null, 'first_name' => 'Other']))->assertCreated();

    $rows = $this->getJson("/api/v1/lookups/contact?id={$first['id']}")->assertOk()->json('data');

    expect($rows)->toHaveCount(1)->and($rows[0]['id'])->toBe($first['id']);

    // Someone who can't see the contact gets nothing back.
    $this->newBrowser()->signIn($this->rep);
    expect($this->getJson("/api/v1/lookups/contact?id={$first['id']}")->assertOk()->json('data'))->toBe([]);
});
