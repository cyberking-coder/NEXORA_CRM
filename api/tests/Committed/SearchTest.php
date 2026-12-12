<?php

declare(strict_types=1);

/*
| InnoDB FULLTEXT (ngram) only sees committed rows, so these tests run without the
| per-test transaction (see tests/Pest.php).
*/

beforeEach(function () {
    $this->tenant = $this->makeTenant();
    $this->owner = $this->makeMember($this->tenant, 'Owner');
    $this->rep = $this->makeMember($this->tenant, 'Sales rep');
});

it('finds records by name, email prefix and phone digits across types', function () {
    $this->signIn($this->owner);
    $company = $this->postJson('/api/v1/companies', ['name' => 'Mehta Foods', 'city' => 'Indore'])->assertCreated()->json('data');
    $this->postJson('/api/v1/contacts', ['first_name' => 'Rohan', 'last_name' => 'Mehta', 'email' => 'rohan@mehtafoods.in', 'phone' => '+91 98111 22334', 'source' => 'Website', 'company_id' => $company['id']])->assertCreated();
    $this->postJson('/api/v1/leads', ['first_name' => 'Sana', 'email' => 'sana@x.in', 'company_name' => 'Mehta Foods', 'source' => 'Referral'])->assertCreated();
    $this->postJson('/api/v1/deals', ['name' => 'Mehta annual supply', 'value' => 50000])->assertCreated();

    $byName = $this->getJson('/api/v1/search?q=mehta')->assertOk()->json('data');
    expect($byName['contacts'][0]['name'])->toBe('Rohan Mehta')
        ->and($byName['companies'][0]['name'])->toBe('Mehta Foods')
        ->and($byName['leads'][0]['name'])->toBe('Sana')
        ->and($byName['deals'][0]['name'])->toBe('Mehta annual supply')
        ->and($byName['deals'][0]['value'])->toBe('50000.00')
        ->and($byName['invoices'])->toBe([]);

    expect($this->getJson('/api/v1/search?q=rohan@meh')->json('data.contacts.0.name'))->toBe('Rohan Mehta')
        ->and($this->getJson('/api/v1/search?q=98111 22334')->json('data.contacts.0.name'))->toBe('Rohan Mehta')
        ->and($this->getJson('/api/v1/search?q=zzzz')->json('data.contacts'))->toBe([]);
});

it('matches Indian names in parts with ngram search', function () {
    $this->signIn($this->owner);
    $this->postJson('/api/v1/contacts', ['first_name' => 'Venkataraman', 'last_name' => 'Subramaniam', 'email' => 'v@s.in', 'source' => 'Website'])->assertCreated();

    expect($this->getJson('/api/v1/search?q=subram')->json('data.contacts.0.name'))->toBe('Venkataraman Subramaniam')
        ->and($this->getJson('/api/v1/lookups/contact?q=venkat')->json('data.0.name'))->toBe('Venkataraman Subramaniam');
});

it('never shows records outside the viewer’s visibility or business', function () {
    $this->signIn($this->owner);
    $this->postJson('/api/v1/contacts', ['first_name' => 'Hidden', 'last_name' => 'Owner', 'email' => 'h@o.in', 'source' => 'Website'])->assertCreated();

    $other = $this->makeTenant('Other Co');
    $this->newBrowser()->signIn($this->makeMember($other, 'Owner'));
    $this->postJson('/api/v1/contacts', ['first_name' => 'Hidden', 'last_name' => 'Elsewhere', 'email' => 'h@e.in', 'source' => 'Website'])->assertCreated();

    $this->newBrowser()->signIn($this->rep);
    expect($this->getJson('/api/v1/search?q=hidden')->json('data.contacts'))->toBe([]);

    $this->newBrowser()->signIn($this->owner);
    expect(collect($this->getJson('/api/v1/search?q=hidden')->json('data.contacts'))->pluck('name')->all())->toBe(['Hidden Owner']);
});

it('searches lists with q and treats search syntax as plain text', function () {
    $this->signIn($this->owner);
    $company = $this->postJson('/api/v1/companies', ['name' => 'Mehta Foods'])->json('data');
    $contact = $this->postJson('/api/v1/contacts', ['first_name' => 'Anita', 'email' => 'anita@mehta.in', 'source' => 'Website', 'company_id' => $company['id']])->json('data');
    $this->postJson('/api/v1/deals', ['name' => 'Annual supply', 'value' => 120000, 'contact_id' => $contact['id']])->assertCreated();

    $this->getJson('/api/v1/companies?q=Mehta')->assertOk()
        ->assertJsonPath('data.0.stats.contacts', 1)
        ->assertJsonPath('data.0.stats.open_deals', 1)
        ->assertJsonPath('data.0.stats.pipeline_value', '120000.00');

    foreach (['+mehta -foods', '"mehta', 'mehta*', '@@@', '(x) ~y <z'] as $q) {
        $this->getJson('/api/v1/contacts?q='.urlencode($q))->assertOk();
        $this->getJson('/api/v1/search?q='.urlencode($q))->assertOk();
    }
    $this->getJson('/api/v1/tickets?q=TKT-000001')->assertOk();
});
