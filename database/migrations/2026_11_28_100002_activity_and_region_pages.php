<?php

use App\Models\Activity;
use App\Models\Destination;
use App\Models\Region;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * The landing pages of every activity and of the regions (Everest Region Treks...). A region page is the general activity page for the trips of
 * that region. Text for all of them is loaded from database/seeders/data/{activity,region}-pages.json and fills only what is still empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('regions', function (Blueprint $t) {
            $t->foreignId('destination_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $t->foreignId('activity_id')->nullable()->after('destination_id')->constrained()->nullOnDelete();
            $t->text('body')->nullable()->after('intro');
            $t->string('trips_heading')->nullable()->after('body');
            $t->string('content_heading')->nullable()->after('trips_heading');
            $t->json('content')->nullable()->after('content_heading');
            $t->json('faqs')->nullable()->after('content');
        });

        $pic = function ($model, $trips) {
            return $trips->map->cardImage->filter()->first()?->id;
        };

        $acts = json_decode(File::get(database_path('seeders/data/activity-pages.json')), true);
        foreach ($acts as $slug => $c) {
            $a = Activity::where('slug', $slug)->with('destination')->first();
            if (! $a || filled($a->body)) {
                continue;   // missing, or already written
            }
            $trips = \App\Models\Trip::where('activity_id', $a->id)->where('status', 'published')->with('cardImage')->orderBy('sort')->get();
            $a->update([
                'intro' => $c['lead'],
                'body' => $c['body'],
                'trips_heading' => $a->trips_heading ?: $c['trips_heading'],
                'content_heading' => $a->content_heading ?: $c['content_heading'],
                'content' => $a->content ?: $c['content'],
                'faqs' => $a->faqs ?: $c['faqs'],
                'seo' => $a->seo ?: $c['seo'],
                'hero_media_id' => $a->hero_media_id ?: ($pic(null, $trips) ?: $a->destination?->hero_media_id),
            ]);
        }

        $nepal = Destination::where('slug', 'nepal')->first();
        $trek = Activity::where('slug', 'trekking-in-nepal')->first();
        $regions = json_decode(File::get(database_path('seeders/data/region-pages.json')), true);
        foreach ($regions as $slug => $c) {
            $r = Region::where('slug', $slug)->first();
            if (! $r || filled($r->body)) {
                continue;
            }
            $r->update([
                'destination_id' => $r->destination_id ?: $nepal?->id,
                'activity_id' => $r->activity_id ?: $trek?->id,
                'intro' => $c['lead'],
                'body' => $c['body'],
                'trips_heading' => $r->trips_heading ?: $c['trips_heading'],
                'content_heading' => $r->content_heading ?: null,
                'content' => $r->content ?: $c['content'],
                'faqs' => $r->faqs ?: $c['faqs'],
                'seo' => $r->seo ?: $c['seo'],
                'hero_media_id' => $r->hero_media_id ?: $nepal?->hero_media_id,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('regions', function (Blueprint $t) {
            $t->dropConstrainedForeignId('destination_id');
            $t->dropConstrainedForeignId('activity_id');
            $t->dropColumn(['body', 'trips_heading', 'content_heading', 'content', 'faqs']);
        });
    }
};
