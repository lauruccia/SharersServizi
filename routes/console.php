<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Cancellazioni e spostamenti fatti su Google Calendar arrivano nel portale entro pochi minuti.
// Richiede il cron di cPanel che lancia lo scheduler (docs/08-deploy-cpanel.md).
Schedule::command('google:sync')->everyFiveMinutes()->withoutOverlapping(10);
