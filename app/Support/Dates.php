<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * "Today" for departures is the day it is in Nepal (where the trips start), not on the server clock.
 * The server runs in UTC, which is a day behind Nepal from midnight to 5:45 am: without this, yesterday's
 * departures were still listed and could still be picked in the calendar during those hours.
 */
class Dates
{
    public static function timezone(): string
    {
        return config('app.business_timezone', 'Asia/Kathmandu');
    }

    public static function now(): Carbon
    {
        return now(self::timezone());
    }

    /** YYYY-MM-DD */
    public static function today(): string
    {
        return self::now()->toDateString();
    }
}
