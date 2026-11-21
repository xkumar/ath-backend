<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('itinerary_days', function (Blueprint $t) {
            $t->json('altitudes')->nullable();      // [{place, altitude_m}] - a day can have several places
            $t->string('drive')->nullable();
            $t->string('flight')->nullable();
        });

        foreach (DB::table('itinerary_days')->whereNotNull('altitude_m')->get(['id', 'altitude_m']) as $d) {
            DB::table('itinerary_days')->where('id', $d->id)->update(['altitudes' => json_encode([['place' => '', 'altitude_m' => $d->altitude_m]])]);
        }

        // the short itinerary text becomes rich text
        foreach (DB::table('itinerary_days')->whereNotNull('summary')->get(['id', 'summary']) as $d) {
            if (! str_starts_with(ltrim($d->summary), '<')) {
                DB::table('itinerary_days')->where('id', $d->id)->update(['summary' => '<p>'.e($d->summary).'</p>']);
            }
        }

        Schema::table('itinerary_days', fn (Blueprint $t) => $t->dropColumn('altitude_m'));
    }

    public function down(): void
    {
        Schema::table('itinerary_days', fn (Blueprint $t) => $t->unsignedInteger('altitude_m')->nullable());
        Schema::table('itinerary_days', fn (Blueprint $t) => $t->dropColumn(['altitudes', 'drive', 'flight']));
    }
};
