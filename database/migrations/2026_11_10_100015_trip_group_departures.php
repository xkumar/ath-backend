<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $t) {
            $t->boolean('group_departures')->default(true);          // show the group departures on the trip page
            $t->longText('group_departure_note')->nullable();        // text above the departure list
            $t->unsignedSmallInteger('group_max_seats')->default(14);
        });

        $generic = '<p>Choose a departure date below and book your place. Limited spaces, so book early.</p>';
        DB::table('trips')->update(['group_departure_note' => $generic]);
        DB::table('trips')->where('slug', 'everest-base-camp-trek')->update(['group_departure_note' => '<p>Secure your spot on one of Tripadvisor’s Top 1% experiences worldwide. Our Everest Base Camp Trek is awarded the 2026 Travellers’ Choice Best of the Best in Nature &amp; Outdoor Trips. Limited spaces, so book early.</p>']);
    }

    public function down(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn(['group_departures', 'group_departure_note', 'group_max_seats']));
    }
};
