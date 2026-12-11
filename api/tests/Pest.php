<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
| Feature tests boot the application and run each test in a transaction on the MySQL test
| database. Unit tests boot the application too (config, facades) but touch no database.
| Test doubles (Http::fake, Queue::fake, Mail::fake) are required here and forbidden in
| application code (D-046).
*/
pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
pest()->extend(TestCase::class)->in('Unit');

/** Asserts a response is RFC 9457 problem+json with the given status and stable code. */
function assertProblem(TestResponse $response, int $status, string $code): void
{
    $response->assertStatus($status)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('status', $status)
        ->assertJsonPath('code', $code)
        ->assertJsonStructure(['type', 'title', 'status', 'detail', 'code', 'request_id']);
    expect($response->json('request_id'))->toBe($response->headers->get('X-Request-Id'));
}
