<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Payments whose callback never arrived get checked with the bank every 5 minutes.
\Illuminate\Support\Facades\Schedule::command('payments:inquire')->everyFiveMinutes()->withoutOverlapping();
