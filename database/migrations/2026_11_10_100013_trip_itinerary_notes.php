<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->json('itinerary_notes')->nullable());   // keys of the Site settings notes shown under the itinerary

        DB::table('trips')->update(['itinerary_notes' => json_encode(['general'])]);
        DB::table('trips')->where('slug', 'everest-base-camp-trek')->update(['itinerary_notes' => json_encode(['general', 'lukla'])]);
    }

    public function down(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn('itinerary_notes'));
    }
};
