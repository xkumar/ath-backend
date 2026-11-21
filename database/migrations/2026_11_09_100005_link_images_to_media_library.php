<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every image on the site is chosen from the media library (Curator's `curator` table).
 * The old placeholder `media` table is dropped and its columns now point at `curator`.
 */
return new class extends Migration
{
    /** table => column that already existed as a link to the old media table */
    private const LINKS = [
        'activities' => 'hero_media_id', 'destinations' => 'hero_media_id', 'regions' => 'hero_media_id', 'posts' => 'featured_media_id',
        'reviews' => 'photo_media_id', 'team_members' => 'photo_media_id', 'trip_media' => 'media_id', 'trust_items' => 'media_id',
        'video_reviews' => 'thumbnail_media_id',
    ];

    public function up(): void
    {
        foreach (self::LINKS as $table => $column) {
            Schema::table($table, fn (Blueprint $t) => $t->dropForeign([$column]));
        }
        Schema::dropIfExists('media');
        foreach (self::LINKS as $table => $column) {
            Schema::table($table, fn (Blueprint $t) => $t->foreign($column)->references('id')->on('curator')->nullOnDelete());
        }

        Schema::table('trips', function (Blueprint $t) {
            foreach (['card_image_id', 'map_image_id', 'map_file_id'] as $c) {
                $t->foreignId($c)->nullable()->constrained('curator')->nullOnDelete();
            }
        });
        Schema::table('itinerary_days', fn (Blueprint $t) => $t->json('photo_ids')->nullable());
        Schema::table('trip_media', fn (Blueprint $t) => $t->string('path')->nullable()->change());
    }

    public function down(): void
    {
        Schema::table('itinerary_days', fn (Blueprint $t) => $t->dropColumn('photo_ids'));
        Schema::table('trips', function (Blueprint $t) {
            foreach (['card_image_id', 'map_image_id', 'map_file_id'] as $c) {
                $t->dropConstrainedForeignId($c);
            }
        });
        foreach (self::LINKS as $table => $column) {
            Schema::table($table, fn (Blueprint $t) => $t->dropForeign([$column]));
        }
    }
};
