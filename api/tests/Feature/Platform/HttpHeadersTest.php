<?php

declare(strict_types=1);

it('echoes a safe incoming request id and replaces an unsafe one', function () {
    $this->getJson('/api/v1/health', ['X-Request-Id' => 'lb-1234abcd'])->assertHeader('X-Request-Id', 'lb-1234abcd');

    $id = $this->getJson('/api/v1/health', ['X-Request-Id' => "bad id\n<script>"])->headers->get('X-Request-Id');
    expect($id)->toMatch('/^[0-9A-HJKMNP-TV-Z]{26}$/');
});

it('sends security headers on API responses', function () {
    $this->getJson('/api/v1/health')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'")
        ->assertHeaderMissing('X-Powered-By');
});

it('adds HSTS on HTTPS requests', function () {
    $this->getJson('https://localhost/api/v1/health')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
});

it('allows CORS with credentials only from the configured app origin', function () {
    $allowed = $this->call('OPTIONS', '/api/v1/health', server: [
        'HTTP_ORIGIN' => 'https://app.nexora.test',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
    ]);
    $allowed->assertHeader('Access-Control-Allow-Origin', 'https://app.nexora.test')
        ->assertHeader('Access-Control-Allow-Credentials', 'true');

    $denied = $this->call('OPTIONS', '/api/v1/health', server: [
        'HTTP_ORIGIN' => 'https://evil.example',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
    ]);
    // The allowed origin is fixed, so a browser on any other origin is refused.
    expect($denied->headers->get('Access-Control-Allow-Origin'))->not->toBe('https://evil.example');
});

it('answers the root URL with a pointer to the health endpoint', function () {
    $this->getJson('/')->assertOk()->assertJsonPath('name', 'NEXORA API');
});

it('keeps the API docs closed when they are disabled outside local', function () {
    $this->get('/docs/api')->assertForbidden();
});

it('keeps Horizon and Pulse closed outside local', function () {
    $this->get('/horizon')->assertForbidden();
    $this->get('/pulse')->assertForbidden();
});
