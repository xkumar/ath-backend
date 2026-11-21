<?php

use App\Models\PostCategory;
use App\Models\Trip;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Blog category pages (/category/x/, the same addresses as the old WordPress site). A category has an optional page title, an intro,
 * its own SEO fields and a related trip; "has_page" switches the page on (off = the address goes to the blog). The categories of
 * the old site that are missing here are added, and the Everest one gets the old address.
 */
return new class extends Migration
{
    private const ON = [
        'everest-base-camp-trek' => ['Everest Base Camp Trek', 'Guides, tips and answers for planning the Everest Base Camp trek: the route, permits, weather, altitude, packing and what each day is like.', 'everest-base-camp-trek'],
        'annapurna-base-camp-trek' => ['Annapurna Base Camp Trek', 'Everything we have written about the Annapurna Base Camp trek: the route, the best time to go, permits, accommodation and how to prepare.', 'annapurna-base-camp-trek'],
        'annapurna-circuit-trek' => ['Annapurna Circuit Trek', 'Articles about the Annapurna Circuit: how long it takes, the Thorong La pass, road changes, the best season and what to pack.', null],
        'manaslu-circuit-trek' => ['Manaslu Circuit Trek', 'Articles about the Manaslu Circuit: permits and guides for the restricted area, the Larkya La pass, the best season and the route day by day.', 'manaslu-circuit-trek'],
        'kailash-mansarovar-yatra' => ['Kailash Mansarovar Yatra', 'Articles about the Kailash Mansarovar Yatra: the route from Nepal, permits, altitude, the kora and what to expect on the pilgrimage.', null],
        'ask-an-expert' => ['Ask an Expert', 'Questions travellers ask us about trekking in Nepal, answered by our team of guides and trip planners.', null],
    ];

    private const OFF = [
        'nepal-general' => 'Nepal General', 'life-time-experience' => 'Life time Experience', 'lifestyle' => 'Life Style', 'general' => 'General', 'flora-and-fauna' => 'Flora & Fauna',
        'festival' => 'Festival', 'community-support' => 'Community Support', 'charitable-cause' => 'Charitable Cause', 'awards-and-achievements' => 'Awards and Achievements', 'adventure-and-fun' => 'Adventure and Fun',
    ];

    public function up(): void
    {
        Schema::table('post_categories', function (Blueprint $t) {
            $t->boolean('has_page')->default(false)->after('slug');
            $t->string('title')->nullable()->after('has_page');
            $t->text('intro')->nullable()->after('title');
            $t->foreignId('trip_id')->nullable()->after('intro')->constrained()->nullOnDelete();
            $t->json('seo')->nullable()->after('trip_id');
        });

        // the old address of the Everest category (the model makes the redirect from the old one)
        if ($hub = PostCategory::where('slug', 'everest-base-camp-trek-information-hub')->first()) {
            $hub->update(['slug' => 'everest-base-camp-trek']);
        }
        $sort = (int) PostCategory::max('sort');
        foreach (self::ON as $slug => [$name, $intro, $tripSlug]) {
            $c = PostCategory::firstOrNew(['slug' => $slug]);
            if (! $c->exists) {
                $c->name = $name;
                $c->sort = ++$sort;
            }
            $c->has_page = true;
            $c->intro = $c->intro ?: $intro;
            $c->trip_id = $c->trip_id ?: ($tripSlug ? Trip::where('slug', $tripSlug)->value('id') : null);
            $c->save();
        }
        foreach (self::OFF as $slug => $name) {
            PostCategory::firstOrCreate(['slug' => $slug], ['name' => $name, 'sort' => ++$sort]);
        }
    }

    public function down(): void
    {
        Schema::table('post_categories', function (Blueprint $t) {
            $t->dropConstrainedForeignId('trip_id');
            $t->dropColumn(['has_page', 'title', 'intro', 'seo']);
        });
    }
};
