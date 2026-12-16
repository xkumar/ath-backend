<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Departures > Private trip: its own minimum number of participants and booking deadline.
 * private_min_pax was never shown or used (2 on every trip); trips start with the values their private dates follow today.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $t) {
            $t->unsignedTinyInteger('private_min_pax')->default(1)->change();
            $t->unsignedSmallInteger('private_booking_deadline_days')->default(3);
        });
        DB::table('trips')->update(['private_min_pax' => DB::raw('min_participants'), 'private_booking_deadline_days' => DB::raw('booking_deadline_days')]);
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $t) {
            $t->unsignedTinyInteger('private_min_pax')->default(2)->change();
            $t->dropColumn('private_booking_deadline_days');
        });
    }
};
