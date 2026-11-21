<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('itinerary_days', fn (Blueprint $t) => $t->json('activities')->nullable());   // [{type, duration}]

        foreach (DB::table('itinerary_days')->get(['id', 'drive', 'flight', 'duration']) as $d) {
            $rows = [];
            foreach (['drive' => 'drive', 'flight' => 'flight', 'duration' => 'trek'] as $col => $type) {
                if (filled($d->$col)) {
                    $rows[] = ['type' => $type, 'duration' => $d->$col];
                }
            }
            if ($rows) {
                DB::table('itinerary_days')->where('id', $d->id)->update(['activities' => json_encode($rows)]);
            }
        }

        Schema::table('itinerary_days', fn (Blueprint $t) => $t->dropColumn(['drive', 'flight', 'duration']));
    }

    public function down(): void
    {
        Schema::table('itinerary_days', function (Blueprint $t) {
            $t->string('drive')->nullable();
            $t->string('flight')->nullable();
            $t->string('duration')->nullable();
            $t->dropColumn('activities');
        });
    }
};
