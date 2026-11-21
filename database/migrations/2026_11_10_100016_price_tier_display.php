<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('price_tiers', fn (Blueprint $t) => $t->boolean('is_display')->default(false));   // the price shown as "From USD x" (one per trip)

        // keep the price that is shown today: the tier that covers 2 people, else the cheapest
        foreach (DB::table('price_tiers')->whereNull('departure_id')->get()->groupBy('trip_id') as $tiers) {
            $two = $tiers->first(fn ($p) => $p->min_pax <= 2 && ($p->max_pax === null || $p->max_pax >= 2)) ?? $tiers->sortBy('price_cents')->first();
            DB::table('price_tiers')->where('id', $two->id)->update(['is_display' => true]);
        }
    }

    public function down(): void
    {
        Schema::table('price_tiers', fn (Blueprint $t) => $t->dropColumn('is_display'));
    }
};
