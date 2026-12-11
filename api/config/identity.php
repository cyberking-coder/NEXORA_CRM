<?php

declare(strict_types=1);

return [
    // Self-service sign-up (POST /auth/register). Set false to allow invitations only.
    'registration_enabled' => (bool) env('REGISTRATION_ENABLED', true),

    // Links in emails (password reset, invitations) point at the web app.
    'frontend_url' => rtrim((string) env('FRONTEND_URL', 'http://localhost:3000'), '/'),

    // Failed sign-ins per account before it is locked, and for how long (D-034).
    'lockout' => ['attempts' => 10, 'minutes' => 15],

    // Email sign-in codes and email verification codes.
    'codes' => ['ttl_minutes' => 10, 'attempts' => 5, 'resend_seconds' => 60],

    'invitation_days' => 7,

    'api_tokens' => ['default_days' => 90, 'max_days' => 365],
];
