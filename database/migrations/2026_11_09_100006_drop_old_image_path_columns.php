<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Images are chosen from the media library now; the plain file-path columns are no longer used. */
return new class extends Migration
{
    private const COLUMNS = [
        'destinations' => ['image'], 'activities' => ['image'], 'regions' => ['image'], 'team_members' => ['photo'], 'reviews' => ['photo'],
        'posts' => ['image'], 'video_reviews' => ['thumbnail'], 'trust_items' => ['image'], 'trips' => ['card_image', 'map_image', 'map_file'],
        'trip_media' => ['path', 'alt'], 'itinerary_days' => ['photos'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn($columns));
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            Schema::table($table, function (Blueprint $t) use ($columns) {
                foreach ($columns as $c) {
                    $c === 'photos' ? $t->json($c)->nullable() : $t->string($c)->nullable();
                }
            });
        }
    }
};
