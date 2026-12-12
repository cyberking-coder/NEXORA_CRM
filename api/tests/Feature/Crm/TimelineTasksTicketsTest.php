<?php

declare(strict_types=1);

use App\Modules\Crm\Models\Activity;
use App\Modules\Tenancy\Support\Tenancy;

beforeEach(function () {
    $this->tenant = $this->makeTenant();
    $this->owner = $this->makeMember($this->tenant, 'Owner');
    $this->rep = $this->makeMember($this->tenant, 'Sales rep');
    $this->agent = $this->makeMember($this->tenant, 'Support');
});

function aContact(object $test, string $email = 'ravi@kumar.in'): array
{
    return $test->postJson('/api/v1/contacts', ['first_name' => 'Ravi', 'last_name' => 'Kumar', 'email' => $email, 'phone' => '+91 98765 43210', 'source' => 'Website'])
        ->assertCreated()->json('data');
}

it('logs a note with mentions and notifies each mentioned member once', function () {
    $this->signIn($this->owner);
    $contact = aContact($this);

    $logged = $this->postJson('/api/v1/activities', [
        'subject' => 'contact', 'id' => $contact['id'], 'type' => 'note', 'body' => 'Asked for a quote',
        'mentions' => [$this->rep->ulid, $this->rep->ulid, $this->owner->ulid],
    ])->assertCreated()->json('data');

    expect($logged['type'])->toBe('note')->and($logged['title'])->toBe('Note added')->and($logged['contact']['id'])->toBe($contact['id']);

    $this->newBrowser()->signIn($this->rep);
    $bell = $this->getJson('/api/v1/notifications')->assertOk();
    expect($bell->json('meta.unread'))->toBe(1)
        ->and($bell->json('data.0.kind'))->toBe('mention')
        ->and($bell->json('data.0.href'))->toBe("/contacts/{$contact['id']}");
    $this->postJson('/api/v1/notifications/read')->assertOk()->assertJsonPath('data.marked', 1);
    expect($this->getJson('/api/v1/notifications?unread=1')->json('data'))->toBe([]);

    // Mentioning yourself doesn't ping you.
    $this->newBrowser()->signIn($this->owner);
    expect($this->getJson('/api/v1/notifications')->json('meta.unread'))->toBe(0);
});

it('needs a body for a note and refuses a future time or unknown member', function () {
    $this->signIn($this->owner);
    $contact = aContact($this);

    $response = $this->postJson('/api/v1/activities', ['subject' => 'contact', 'id' => $contact['id'], 'type' => 'note', 'occurred_at' => now()->addDay()->toIso8601String(), 'mentions' => ['01J00000000000000000000000']]);

    assertProblem($response, 422, 'validation.failed');
    expect($response->json('errors'))->toHaveKeys(['body', 'occurred_at']);
    assertProblem($this->postJson('/api/v1/activities', ['subject' => 'contact', 'id' => $contact['id'], 'type' => 'call', 'mentions' => ['01J00000000000000000000000']]), 422, 'validation.failed');
});

it('pages a timeline with cursors, newest first', function () {
    $this->signIn($this->owner);
    $contact = aContact($this);
    foreach (range(1, 30) as $i) {
        $this->postJson('/api/v1/activities', ['subject' => 'contact', 'id' => $contact['id'], 'type' => 'call', 'title' => "Call {$i}", 'occurred_at' => now()->subMinutes(60 - $i)->toIso8601String()])->assertCreated();
    }

    $first = $this->getJson("/api/v1/activities?subject=contact&id={$contact['id']}&types=call")->assertOk();
    expect($first->json('data'))->toHaveCount(25)->and($first->json('data.0.title'))->toBe('Call 30');

    $second = $this->getJson("/api/v1/activities?subject=contact&id={$contact['id']}&types=call&cursor=".$first->json('meta.next_cursor'))->assertOk();
    expect(collect($second->json('data'))->pluck('title')->all())->toBe(['Call 5', 'Call 4', 'Call 3', 'Call 2', 'Call 1'])
        ->and($second->json('meta.next_cursor'))->toBeNull();

    assertProblem($this->getJson("/api/v1/activities?subject=contact&id={$contact['id']}&cursor=nonsense"), 422, 'validation.failed');
});

it('keeps the feed to records the viewer can see', function () {
    $this->signIn($this->owner);
    $contact = aContact($this);
    $this->postJson('/api/v1/activities', ['subject' => 'contact', 'id' => $contact['id'], 'type' => 'call'])->assertCreated();
    expect($this->getJson('/api/v1/activities/feed')->json('data'))->not->toBeEmpty();

    $this->newBrowser()->signIn($this->rep);
    expect($this->getJson('/api/v1/activities/feed')->json('data'))->toBe([]);
    assertProblem($this->getJson("/api/v1/activities?subject=contact&id={$contact['id']}"), 404, 'resource.not_found');
});

it('creates, assigns, filters and completes tasks', function () {
    $this->signIn($this->owner);
    $contact = aContact($this);
    $task = $this->postJson('/api/v1/tasks', ['title' => 'Send quote', 'due_at' => now()->subHour()->toIso8601String(), 'assignee_id' => $this->rep->ulid, 'contact_id' => $contact['id'], 'priority' => 'High'])
        ->assertCreated()->json('data');
    expect($task['assignee']['id'])->toBe($this->rep->ulid)->and($task['done'])->toBeFalse();

    $this->newBrowser()->signIn($this->rep);
    expect($this->getJson('/api/v1/notifications')->json('data.0.kind'))->toBe('task');
    expect($this->getJson('/api/v1/tasks?filter[when]=overdue&filter[assignee]=me')->json('meta.total'))->toBe(1);

    // Ticking off needs no version; editing does.
    $this->patchJson("/api/v1/tasks/{$task['id']}", ['done' => true])->assertOk()->assertJsonPath('data.done', true);
    assertProblem($this->patchJson("/api/v1/tasks/{$task['id']}", ['title' => 'Changed']), 422, 'validation.failed');
    expect($this->getJson('/api/v1/tasks?filter[when]=done')->json('meta.total'))->toBe(1);

    app(Tenancy::class)->run($this->tenant, fn () => expect(Activity::query()->where('type', 'task')->where('title', 'Task done: Send quote')->exists())->toBeTrue());
});

it('numbers tickets, sets due times from priority and tracks status', function () {
    $this->signIn($this->agent);
    $this->newBrowser()->signIn($this->owner);
    $contact = aContact($this);
    $this->newBrowser()->signIn($this->agent);

    $first = $this->postJson('/api/v1/tickets', ['subject' => 'Invoice wrong', 'contact_id' => $contact['id'], 'priority' => 'Urgent'])->assertCreated()->json('data');
    $second = $this->postJson('/api/v1/tickets', ['subject' => 'Login help', 'contact_id' => $contact['id']])->assertCreated()->json('data');

    expect($first['number'])->toBe('TKT-000001')->and($second['number'])->toBe('TKT-000002')
        ->and($second['priority'])->toBe('Medium')
        ->and(abs(strtotime($first['due_at']) - now()->addHours(4)->getTimestamp()))->toBeLessThan(60)
        ->and(abs(strtotime($second['due_at']) - now()->addHours(72)->getTimestamp()))->toBeLessThan(60);

    $resolved = $this->patchJson("/api/v1/tickets/{$first['id']}", ['lock_version' => $first['lock_version'], 'status' => 'Resolved'])->assertOk()->json('data');
    expect($resolved['resolved_at'])->not->toBeNull()->and($resolved['overdue'])->toBeFalse();

    $this->getJson('/api/v1/tickets?q=tkt-000002')->assertOk()->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/tickets?filter[status]=Resolved')->assertOk()->assertJsonPath('data.0.number', 'TKT-000001');
});

it('keeps ticket numbers per business', function () {
    $this->signIn($this->owner);
    $contact = aContact($this);
    $this->postJson('/api/v1/tickets', ['subject' => 'One', 'contact_id' => $contact['id']])->assertCreated();

    $other = $this->makeTenant();
    $this->newBrowser()->signIn($this->makeMember($other, 'Owner'));
    $theirs = aContact($this, 'x@y.in');

    $this->postJson('/api/v1/tickets', ['subject' => 'Theirs', 'contact_id' => $theirs['id']])->assertCreated()->assertJsonPath('data.number', 'TKT-000001');
});
