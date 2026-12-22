<?php

use Illuminate\Support\Facades\Schedule;

// Shared hosting: ONE cron entry, every 5 minutes (Namecheap minimum):
//   */5 * * * * cd /home/USER/ffarena && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
// Each task is short-lived and bounded; no daemons are required.

Schedule::command('ffarena:sync --budget=50')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('queue:work database --stop-when-empty --max-time=50 --tries=5')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('auth:clear-resets')->daily();
Schedule::command('queue:prune-failed --hours=720')->daily();
Schedule::call(function () {
    \App\Models\AuthToken::where('expires_at', '<', now()->subDays(7))->delete();
    \App\Models\IntegrationJob::where('status', 'DONE')->where('completed_at', '<', now()->subDays(60))->delete();
})->daily();
Schedule::command('ffarena:expire-credentials')->hourly();
Schedule::command('ffarena:backup --no-documents')->dailyAt('03:15')->withoutOverlapping(30);
Schedule::command('ffarena:retention')->dailyAt('04:10'); // dry run: reports only; deletion is an explicit admin action
