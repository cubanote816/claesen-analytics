<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Schedule the Safety Adoption metrics aggregation to run daily at 1:00 AM
Schedule::command('safety:aggregate-adoption')->dailyAt('01:00');

