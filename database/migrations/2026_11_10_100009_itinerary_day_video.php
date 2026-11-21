<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('itinerary_days', function (Blueprint $t) {
            $t->string('video_code', 20)->nullable();   // YouTube video id
            $t->string('video_title')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('itinerary_days', fn (Blueprint $t) => $t->dropColumn(['video_code', 'video_title']));
    }
};
