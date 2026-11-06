<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('analytics:prune')
    ->dailyAt('04:30')
    ->withoutOverlapping()
    ->onOneServer();

// Dart rooms close lazily when read; these only tidy up (and need `schedule:run` on the server).
Schedule::command('darts:close-stale')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('darts:prune')
    ->dailyAt('04:40')
    ->withoutOverlapping()
    ->onOneServer();
