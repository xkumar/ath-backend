<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// a day can now have several videos: the single video_code / video_title pair becomes a list of {code, title}
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('itinerary_days', fn (Blueprint $t) => $t->json('videos')->nullable());
        foreach (DB::table('itinerary_days')->whereNotNull('video_code')->where('video_code', '!=', '')->get(['id', 'video_code', 'video_title']) as $d) {
            DB::table('itinerary_days')->where('id', $d->id)->update(['videos' => json_encode([['code' => $d->video_code, 'title' => $d->video_title]])]);
        }
        Schema::table('itinerary_days', fn (Blueprint $t) => $t->dropColumn(['video_code', 'video_title']));
    }

    public function down(): void
    {
        Schema::table('itinerary_days', function (Blueprint $t) {
            $t->string('video_code', 20)->nullable();
            $t->string('video_title')->nullable();
        });
        foreach (DB::table('itinerary_days')->whereNotNull('videos')->get(['id', 'videos']) as $d) {
            if ($v = json_decode($d->videos, true)[0] ?? null) {
                DB::table('itinerary_days')->where('id', $d->id)->update(['video_code' => $v['code'] ?? null, 'video_title' => $v['title'] ?? null]);
            }
        }
        Schema::table('itinerary_days', fn (Blueprint $t) => $t->dropColumn('videos'));
    }
};
