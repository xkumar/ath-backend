<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Add-ons are now picked on each trip (Booking & prices tab). An add-on that used to apply to every trip is attached to every trip,
// so nothing disappears from the booking form.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('addons', 'applies_to_all_trips')) {
            $tripIds = DB::table('trips')->pluck('id');
            foreach (DB::table('addons')->where('applies_to_all_trips', true)->pluck('id') as $addonId) {
                foreach ($tripIds as $tripId) {
                    DB::table('addon_trip')->updateOrInsert(['addon_id' => $addonId, 'trip_id' => $tripId], []);
                }
            }
            Schema::table('addons', fn (Blueprint $t) => $t->dropColumn('applies_to_all_trips'));
        }
    }

    public function down(): void
    {
        Schema::table('addons', fn (Blueprint $t) => $t->boolean('applies_to_all_trips')->default(false));
    }
};
