<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('itinerary_days', fn (Blueprint $t) => $t->decimal('distance_km', 6, 1)->nullable());

        // keep any distance that already starts with a number of km ("8 km / 4.97 mi" -> 8)
        foreach (DB::table('itinerary_days')->whereNotNull('distance')->get(['id', 'distance']) as $d) {
            if (preg_match('/^\s*(\d+(?:\.\d+)?)/', $d->distance, $m)) {
                DB::table('itinerary_days')->where('id', $d->id)->update(['distance_km' => $m[1]]);
            }
        }

        Schema::table('itinerary_days', fn (Blueprint $t) => $t->dropColumn('distance'));
    }

    public function down(): void
    {
        Schema::table('itinerary_days', fn (Blueprint $t) => $t->string('distance')->nullable());
        Schema::table('itinerary_days', fn (Blueprint $t) => $t->dropColumn('distance_km'));
    }
};
