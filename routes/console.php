<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('erp:harian')->dailyAt('01:00')->withoutOverlapping();
Schedule::command('erp:sinkron')->everyTenMinutes()->withoutOverlapping(30)->runInBackground();
// Cukup satu cron di hosting: antrean email, WhatsApp, dan webhook ikut dijalankan di sini.
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')->everyMinute()->withoutOverlapping()->runInBackground();
Schedule::command('queue:prune-failed --hours=720')->weekly();
