<?php

declare(strict_types=1);

/*
| Operational alerts (D-041): failed jobs and backed-up queues. Leave both empty to log only.
*/
return [
    'alert_email' => env('OPS_ALERT_EMAIL'),
    'slack_webhook_url' => env('OPS_SLACK_WEBHOOK_URL'),
    // One alert per job class within this window, so a failing provider can't flood the channel.
    'alert_throttle_minutes' => (int) env('OPS_ALERT_THROTTLE_MINUTES', 10),
];
