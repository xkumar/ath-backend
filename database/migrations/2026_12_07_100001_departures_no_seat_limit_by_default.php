<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A departure only has a seat limit when one is set (0 = no limit). The numbers 14 and 12 were the automatic defaults, not choices,
 * so those become "no limit"; any other number was typed by someone and stays. Seats already booked are kept as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('departures')->whereIn('capacity', [12, 14])->update(['capacity' => 0]);
    }

    public function down(): void
    {
        DB::table('departures')->where('capacity', 0)->update(['capacity' => 14]);
    }
};
