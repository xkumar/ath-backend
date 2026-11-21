<?php

use App\Models\Activity;
use App\Models\Region;
use App\Models\Trip;
use App\Support\MediaImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * The activity landing page (docs/mockups/activity.html, "Trekking in Nepal"): lead and "read more" text, the regions of the activity
 * (left out for activities without regions), all its trips six at a time, a text with headings, and FAQs. Trekking in Nepal is filled in first.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $t) {
            $t->json('region_ids')->nullable()->after('body');
            $t->string('regions_heading')->nullable()->after('region_ids');
            $t->string('regions_intro')->nullable()->after('regions_heading');
            $t->string('trips_heading')->nullable()->after('regions_intro');
            $t->string('content_heading')->nullable()->after('trips_heading');
            $t->json('content')->nullable()->after('content_heading');
            $t->json('faqs')->nullable()->after('content');
        });

        // the regions of Nepal treks (Everest and Annapurna exist): name, address, one line, the trips that belong to each
        $defs = [
            ['Everest Region', 'everest-region-treks', 'Base camp, Gokyo lakes and the high passes around Sagarmatha.', '/everest|gokyo|island-peak|mera-peak|lobuche|three-passes|ebc-/'],
            ['Annapurna Region', 'annapurna-region-treks', 'The circuit, the sanctuary and Poon Hill, with teahouses all the way.', '/annapurna|ghorepani|poon-hill|mardi|khopra|tilicho|nar-phu|himalayan-highlights/'],
            ['Langtang Region', 'langtang-region-treks', 'A quick escape north of Kathmandu through valley villages.', '/langtang|helambu/'],
            ['Manaslu Region', 'manaslu-region-treks', 'A restricted-area circuit round the eighth highest mountain, with Tsum Valley.', '/manaslu|tsum/'],
            ['Mustang Region', 'mustang-region-treks', 'The old walled kingdom in the rain shadow of the Himalaya.', '/mustang/'],
            ['Dhaulagiri Region', 'dhaulagiri-region-treks', 'A rugged circuit round the seventh highest mountain.', '/dhaulagiri/'],
            ['Dolpo Region', 'dolpo-region-treks', 'Remote Tibetan-style valleys in the far west.', '/dolpo/'],
            ['Kanchenjunga Region', 'kanchenjunga-region-treks', 'The far east, below the third highest mountain.', '/kanchenjunga/'],
            ['Kathmandu Valley', 'kathmandu-valley-treks', 'Short hill walks that start at the edge of the city.', '/shivapuri|chisapani/'],
        ];
        $activity = Activity::where('slug', 'trekking-in-nepal')->first();
        if (! $activity) {
            return;
        }
        $trips = Trip::where('activity_id', $activity->id)->with('cardImage')->get();
        $ids = [];
        foreach ($defs as $i => [$name, $slug, $line, $match]) {
            $mine = $trips->filter(fn ($t) => preg_match($match, $t->slug) && ! str_ends_with($t->slug, '-copy'));
            $region = Region::withTrashed()->where('slug', $slug)->orWhere('slug', str_replace('-treks', '', $slug))->first()
                ?? new Region(['name' => $name, 'slug' => $slug]);
            $region->fill(['name' => $name, 'slug' => $slug, 'sort' => $i]);
            if (blank($region->intro)) {
                $region->intro = $line;
            }
            if (! $region->hero_media_id) {
                $region->hero_media_id = $mine->map->cardImage->filter()->first()?->id;
            }
            $region->save();
            if ($mine->isNotEmpty()) {
                $region->trips()->syncWithoutDetaching($mine->pluck('id')->all());
            }
            $ids[] = $region->id;
        }

        Storage::disk('public')->put('activities/trekking-in-nepal.webp', File::get(database_path('seeders/data/activities/trekking-in-nepal.webp')));
        $hero = MediaImporter::fromPath('activities/trekking-in-nepal.webp', 'Trekkers on a mountain trail in Nepal');

        $activity->update([
            'intro' => 'From short, easy walks to demanding routes below icy peaks. Trek through the Everest, Annapurna, Langtang, Manaslu, Dhaulagiri and Kanchenjunga regions with local guides who know every trail.',
            'body' => "<p>Trekking is the best way to see Nepal's mountains, villages and culture up close. With years of experience in trekking, climbing and outdoor trips, we plan each route around safe acclimatisation, good teahouses and time to enjoy the places you pass through.</p>"
                .'<p>Our best-known treks include Everest Base Camp, Annapurna Base Camp, the Annapurna Circuit, Tilicho Lake, Upper Mustang, Tsum Valley and the Manaslu Circuit. Every itinerary includes permits, accommodation, meals on the trail and a licensed guide.</p>',
            'hero_media_id' => $activity->hero_media_id ?: $hero?->id,
            'region_ids' => $ids,
            'regions_heading' => 'Trekking regions in Nepal',
            'regions_intro' => 'Pick a region to see all of its treks.',
            'trips_heading' => 'All trekking trips in Nepal',
            'content_heading' => 'Trekking in Nepal: what to know',
            'content' => [
                ['title' => 'Why trek in Nepal', 'text' => "Nepal has eight of the world's fourteen highest peaks and a trail network built over centuries by traders and villagers. You walk from village to village, sleep in family-run teahouses and see the mountains change with every day's climb."],
                ['title' => 'Choosing the right trek', 'text' => 'Start with how many days you have and how much altitude you want. Short walks such as Ghorepani Poon Hill or Langtang Valley suit first-timers. Everest Base Camp and the Annapurna Circuit ask for more time and fitness, and high passes need prior multi-day hiking experience.'],
                ['title' => 'Best time to trek', 'text' => 'Spring (March to May) and autumn (September to November) bring the clearest skies and most stable weather. Winter is quiet and cold at altitude, and the summer monsoon suits rain-shadow areas such as Upper Mustang and Dolpo.'],
                ['title' => 'Teahouses and camping', 'text' => 'Most routes use teahouses with twin rooms, shared bathrooms and hot meals, so you carry only a daypack. Remote and restricted areas often use camping, with a cook team and tents carried by porters.'],
                ['title' => 'Permits and guides', 'text' => 'Most treks need a national park or conservation area permit. Restricted areas such as Manaslu, Upper Mustang and Dolpo need a special permit and a licensed guide. We arrange every permit as part of your booking.'],
                ['title' => 'Safety and altitude', 'text' => 'Itineraries include rest days for acclimatisation, and your guide watches for the signs of altitude sickness. Travel insurance that covers trekking to your highest altitude and helicopter evacuation is required.'],
            ],
            'faqs' => [
                ['question' => 'When is the best time to trek in Nepal?', 'answer' => 'Spring (March to May) and autumn (September to November) bring the clearest skies and stable weather. Winter is quiet and cold at altitude; the summer monsoon suits rain-shadow areas such as Upper Mustang and Dolpo.'],
                ['question' => 'Do I need previous trekking experience?', 'answer' => 'Not for most treks. Routes like Ghorepani Poon Hill or Langtang Valley suit first-timers with good general fitness. High passes and trekking peaks need prior multi-day hiking experience.'],
                ['question' => 'How fit do I need to be?', 'answer' => 'You should be comfortable walking 5 to 7 hours a day for several days in a row. We send a training plan after booking and set the pace for acclimatisation.'],
                ['question' => 'Which permits are needed?', 'answer' => 'Most treks need a national park or conservation area permit and a local area permit. Restricted areas such as Manaslu, Upper Mustang and Dolpo also need a special permit. We arrange all of them.'],
                ['question' => 'Can I trek privately rather than in a group?', 'answer' => 'Yes. Every trek can run as a private trip on dates you choose. Many treks also have fixed group departures, marked "Group & Private".'],
            ],
            'seo' => ['title' => 'Trekking in Nepal with Local Guides', 'description' => 'Treks in Nepal with local guides: Everest, Annapurna, Langtang, Manaslu, Dhaulagiri and Kanchenjunga, from short walks to demanding high passes.'],
        ]);
    }

    public function down(): void
    {
        Schema::table('activities', fn (Blueprint $t) => $t->dropColumn(['region_ids', 'regions_heading', 'regions_intro', 'trips_heading', 'content_heading', 'content', 'faqs']));
    }
};
