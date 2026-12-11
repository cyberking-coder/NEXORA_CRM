<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

/*
| Scheduled jobs. Times are Asia/Kolkata (config/app.php schedule_timezone, D-020).
| The scheduler runs as its own container: `php artisan schedule:work`.
*/

Schedule::command('horizon:snapshot')->everyFiveMinutes();
Schedule::command('queue:prune-failed --hours=720')->dailyAt('03:10');
Schedule::command('queue:prune-batches --hours=168')->dailyAt('03:20');
Schedule::command('sanctum:prune-expired --hours=24')->dailyAt('03:30');

// CRM housekeeping (Phase 3): unworked leads move on, scores decay, the bin empties after 30 days.
Schedule::command('crm:maintain reassign')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();
Schedule::command('crm:maintain rescore')->dailyAt('02:40')->withoutOverlapping(120)->onOneServer();
Schedule::command('crm:maintain purge')->dailyAt('03:50')->withoutOverlapping(120)->onOneServer();
