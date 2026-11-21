<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fields the trip page and home page mockups need, plus per-trip-only booking provider. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departures', function (Blueprint $t) {
            $t->dropColumn('provider_override');           // provider is set per trip only
        });

        Schema::table('difficulties', function (Blueprint $t) {
            $t->unsignedTinyInteger('level')->default(1)->after('slug');   // "4 of 5"
        });

        Schema::table('trips', function (Blueprint $t) {
            $t->text('difficulty_note')->nullable();
            $t->string('inclusions_title')->nullable();
            $t->text('packing_intro')->nullable();
            $t->text('good_to_know_intro')->nullable();
            $t->string('map_image')->nullable();
            $t->string('map_file')->nullable();            // downloadable map (PDF/image)
            $t->json('elevation_profile')->nullable();    // [{label, altitude_m}]
            $t->string('video_url', 500)->nullable();
            $t->string('video_title')->nullable();
            $t->string('card_image')->nullable();          // listing / menu / home card photo
        });

        Schema::table('trip_media', function (Blueprint $t) {
            $t->unsignedBigInteger('media_id')->nullable()->change();
            $t->string('path')->nullable();
            $t->string('alt')->nullable();
        });

        Schema::table('itinerary_days', function (Blueprint $t) {
            $t->text('summary')->nullable();               // text for the "Short itinerary" list
            $t->json('photos')->nullable();
        });

        Schema::table('faqs', function (Blueprint $t) {
            $t->boolean('show_on_home')->default(false);
            $t->string('group_name', 120)->nullable();     // trip FAQs are grouped by name
        });

        foreach (['destinations' => 'hero_media_id', 'activities' => 'hero_media_id', 'regions' => 'hero_media_id'] as $table => $_) {
            Schema::table($table, fn (Blueprint $t) => $t->string('image')->nullable());
        }
        Schema::table('team_members', fn (Blueprint $t) => $t->string('photo')->nullable());
        Schema::table('reviews', fn (Blueprint $t) => $t->string('photo')->nullable());
        Schema::table('posts', fn (Blueprint $t) => $t->string('image')->nullable());
        Schema::table('video_reviews', fn (Blueprint $t) => $t->string('thumbnail')->nullable());
        Schema::table('trust_items', function (Blueprint $t) {
            $t->string('image')->nullable();
        });
        Schema::table('season_offers', function (Blueprint $t) {
            $t->string('banner_text')->nullable();         // top-bar wording
        });
    }

    public function down(): void
    {
        Schema::table('season_offers', fn (Blueprint $t) => $t->dropColumn('banner_text'));
        Schema::table('trust_items', fn (Blueprint $t) => $t->dropColumn('image'));
        Schema::table('video_reviews', fn (Blueprint $t) => $t->dropColumn('thumbnail'));
        Schema::table('posts', fn (Blueprint $t) => $t->dropColumn('image'));
        Schema::table('reviews', fn (Blueprint $t) => $t->dropColumn('photo'));
        Schema::table('team_members', fn (Blueprint $t) => $t->dropColumn('photo'));
        foreach (['regions', 'activities', 'destinations'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('image'));
        }
        Schema::table('faqs', fn (Blueprint $t) => $t->dropColumn(['show_on_home', 'group_name']));
        Schema::table('itinerary_days', fn (Blueprint $t) => $t->dropColumn(['summary', 'photos']));
        Schema::table('trip_media', fn (Blueprint $t) => $t->dropColumn(['path', 'alt']));
        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn(['difficulty_note', 'inclusions_title', 'packing_intro', 'good_to_know_intro', 'map_image', 'map_file', 'elevation_profile', 'video_url', 'video_title', 'card_image']));
        Schema::table('difficulties', fn (Blueprint $t) => $t->dropColumn('level'));
        Schema::table('departures', fn (Blueprint $t) => $t->string('provider_override', 20)->nullable());
    }
};
