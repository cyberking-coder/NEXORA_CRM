<?php

declare(strict_types=1);

use App\Support\Http\ProblemException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::middleware('api')->prefix('api/v1/_test')->group(function () {
        Route::post('/validate', fn (Request $r) => $r->validate(['email' => ['required', 'email']]));
        Route::get('/boom', fn () => throw new RuntimeException('secret database password in message'));
        Route::get('/conflict', fn () => throw new ProblemException(409, 'record.stale', 'This record changed.', 'Reload and try again.'));
        Route::get('/forbidden', fn () => abort(403));
        Route::get('/throttled', fn () => 'ok')->middleware('throttle:1,1');
    });
});

it('returns 404 problem+json for unknown API routes', function () {
    assertProblem($this->getJson('/api/v1/does-not-exist'), 404, 'resource.not_found');
});

it('returns 404 problem+json even when the client does not ask for JSON', function () {
    assertProblem($this->get('/api/v1/does-not-exist'), 404, 'resource.not_found');
});

it('returns field errors for validation failures', function () {
    $response = $this->postJson('/api/v1/_test/validate', ['email' => 'nope']);

    assertProblem($response, 422, 'validation.failed');
    $response->assertJsonStructure(['errors' => ['email']]);
});

it('hides internal details of unexpected errors', function () {
    $response = $this->getJson('/api/v1/_test/boom');

    assertProblem($response, 500, 'server.error');
    expect($response->getContent())->not->toContain('secret database password');
});

it('renders application problems with their own status and code', function () {
    assertProblem($this->getJson('/api/v1/_test/conflict'), 409, 'record.stale');
    $this->getJson('/api/v1/_test/conflict')->assertJsonPath('detail', 'Reload and try again.');
});

it('maps 403 and 405', function () {
    assertProblem($this->getJson('/api/v1/_test/forbidden'), 403, 'auth.forbidden');
    assertProblem($this->deleteJson('/api/v1/health'), 405, 'http.method_not_allowed');
});

it('returns 429 problem+json with Retry-After when rate limited', function () {
    $this->getJson('/api/v1/_test/throttled')->assertOk();
    $response = $this->getJson('/api/v1/_test/throttled');

    assertProblem($response, 429, 'rate_limited');
    $response->assertHeader('Retry-After');
});
