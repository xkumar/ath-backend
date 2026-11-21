<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A day can also have a driving distance (a transfer by road), shown in km and miles like the trekking distance. */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('itinerary_days', 'driving_distance_km')) {
            Schema::table('itinerary_days', fn (Blueprint $t) => $t->decimal('driving_distance_km', 6, 1)->nullable()->after('distance_km'));
        }
    }

    public function down(): void
    {
        Schema::table('itinerary_days', fn (Blueprint $t) => $t->dropColumn('driving_distance_km'));
    }
};
