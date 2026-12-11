<?php

declare(strict_types=1);

it('reports liveness without touching dependencies', function () {
    config(['app.version' => '1.2.3']);

    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('version', '1.2.3')
        ->assertJsonStructure(['status', 'version', 'time'])
        ->assertHeader('X-Request-Id');
});

it('reports readiness when database, redis, cache, queue and storage answer', function () {
    $this->getJson('/api/v1/health/ready')
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('checks.database.ok', true)
        ->assertJsonPath('checks.redis.ok', true)
        ->assertJsonPath('checks.cache.ok', true)
        ->assertJsonPath('checks.queue.ok', true)
        ->assertJsonPath('checks.storage.ok', true);
});

it('answers 503 and names the failing check when a dependency is down', function () {
    config(['database.redis.default.port' => 1, 'database.redis.default.timeout' => 0.2]);
    app('redis')->purge('default');

    $response = $this->getJson('/api/v1/health/ready');

    $response->assertStatus(503)
        ->assertJsonPath('status', 'unavailable')
        ->assertJsonPath('checks.redis.ok', false)
        ->assertJsonPath('checks.database.ok', true);
    // Failure details are logged, never returned.
    expect($response->getContent())->not->toContain('Connection refused');
});

it('does not rate limit the liveness probe', function () {
    foreach (range(1, 130) as $_) {
        $this->getJson('/api/v1/health')->assertOk();
    }
});

it('offers the readiness check as a console command for worker containers', function () {
    $this->artisan('nexora:health')->assertSuccessful();
});
