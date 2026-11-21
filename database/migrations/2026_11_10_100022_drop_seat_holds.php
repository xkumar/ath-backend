<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Seat holds are not part of checkout, so the table and its setting are removed.
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('seat_holds');
        DB::table('settings')->where('key', 'seat_hold_minutes')->delete();
    }

    public function down(): void
    {
        // intentionally empty: the feature was dropped
    }
};
