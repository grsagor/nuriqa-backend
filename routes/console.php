<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('evri:sync-tracking')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('affiliates:approve-commissions')->dailyAt('03:00')->withoutOverlapping();
