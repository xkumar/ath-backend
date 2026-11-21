<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Which trips show a video review. The existing videos came from the Everest Base Camp page, so they stay on that trip.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('video_review_trip', function (Blueprint $t) {
            $t->foreignId('video_review_id')->constrained()->cascadeOnDelete();
            $t->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $t->primary(['video_review_id', 'trip_id']);
        });

        $ebc = DB::table('trips')->where('slug', 'everest-base-camp-trek')->value('id');
        if ($ebc) {
            foreach (DB::table('video_reviews')->pluck('id') as $id) {
                DB::table('video_review_trip')->insertOrIgnore(['video_review_id' => $id, 'trip_id' => $ebc]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('video_review_trip');
    }
};
