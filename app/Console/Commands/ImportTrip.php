<?php

namespace App\Console\Commands;

use App\Models\Activity;
use App\Models\Destination;
use App\Models\Region;
use App\Support\MediaImporter;
use App\Models\Review;
use App\Models\Trip;
use App\Models\VideoReview;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Loads a trip exported by tools/extract_trip.py. Safe to run again: the trip is found by slug and its content
 * (itinerary, inclusions, FAQs...) is replaced. Departures are never touched.
 */
class ImportTrip extends Command
{
    protected $signature = 'trips:import {file : JSON file from tools/extract_trip.py} {--activity=trekking-in-nepal} {--region=} {--provider=wetravel} {--destination= : destination name when the Country fact does not match one}';

    protected $description = 'Import one trip from an extracted JSON file';

    public function handle(): int
    {
        $d = json_decode(file_get_contents($this->argument('file')), true);
        $f = fn (string $k) => $d['facts'][$k]['value'] ?? null;

        $destination = Destination::where('name', $this->option('destination') ?: $f('Country'))->firstOrFail();
        $activity = Activity::where('slug', $this->option('activity'))->firstOrFail();
        $level = ['Easy' => 1, 'Moderate' => 2, 'Challenging' => 3, 'Strenuous' => 4, 'Extreme' => 5][$f('Difficulty')] ?? null;

        DB::transaction(function () use ($d, $f, $destination, $activity, $level) {
            $trip = Trip::updateOrCreate(['slug' => $d['slug']], [
                'title' => $d['title'],
                'destination_id' => $destination->id,
                'activity_id' => $activity->id,
                'difficulty_name' => $f('Difficulty'),
                'difficulty_level' => $level,
                'activity_label' => $f('Activity'),
                'accommodation_tip' => $d['facts']['Accomodation']['tip'] ?? null,
                'meals_tip' => $d['facts']['Meals']['tip'] ?? null,
                'difficulty_note' => $d['facts']['Difficulty']['tip'] ?? null,
                'duration_days' => (int) $f('Duration'),
                'max_altitude_m' => (int) str_replace(',', '', explode(' ', (string) $f('Max. altitude'))[0]),
                'best_months' => \App\Support\BestSeason::parse($f('Best season')) ?: null,
                'accommodation' => $f('Accomodation'),
                'meals' => $f('Meals'),
                'start_place' => $f('Start/End Point'),
                'end_place' => $f('Start/End Point'),
                'summary' => $d['lead'],
                'overview' => $d['overview_html'],
                'highlights' => $d['highlights'] ? '<ul>'.collect($d['highlights'])->map(fn ($h) => '<li>'.e($h).'</li>')->implode('').'</ul>' : null,
                'booking_provider' => $this->option('provider'),
                'wetravel_ref' => $d['wetravel_uuid'],
                'inclusions_title' => $d['inclusions_title'],
                'packing_intro' => $d['packing_intro'],
                'good_to_know_intro' => $d['good_to_know_intro'],
                'map_image_id' => MediaImporter::fromPath($d['map_image'], $d['title'].' route map', true)?->id,
                'elevation_profile' => $d['elevation'],
                'video_url' => $d['video_url'],
                'video_title' => $d['video_title'],
                'card_image_id' => MediaImporter::fromPath($d['card_image'], $d['gallery'][0]['alt'] ?? $d['title'], true)?->id,
                'seo' => $d['seo'],
                'status' => 'published',
                'published_at' => now(),
            ]);

            if ($region = $this->option('region')) {
                $r = Region::firstOrCreate(['slug' => \Str::slug($region)], ['name' => $region]);
                $trip->regions()->syncWithoutDetaching([$r->id]);
            }

            // Replace the trip's content so the import can be run again.
            $trip->itineraryDays()->delete();
            foreach ($d['itinerary'] as $i => $day) {
                $trip->itineraryDays()->create([
                    'day_no' => $day['day_no'], 'title' => $day['title'], 'summary' => $day['summary'], 'body' => $day['body'],
                    'photo_ids' => array_values(array_filter(array_map(fn ($p) => MediaImporter::fromPath($p['path'], $p['alt'], true)?->id, $day['photos']))), 'sort' => $i,
                ]);
            }

            $li = fn ($items) => '<ul>'.collect($items)->map(fn ($x) => '<li>'.e($x).'</li>')->implode('').'</ul>';
            $groups = collect($d['inclusions'])->where('kind', 'included')->groupBy(fn ($r) => $r['group'] ?: 'General');
            $trip->update([
                'inclusion_groups' => $groups->map(fn ($rows, $name) => ['name' => $name, 'icon' => $this->iconFor($name), 'items' => $li($rows->pluck('text'))])->values()->all(),
                'exclusions' => ($ex = collect($d['inclusions'])->where('kind', 'excluded')->pluck('text'))->isNotEmpty() ? $li($ex) : null,
            ]);

            $trip->packingItems()->delete();
            foreach ($d['packing'] as $i => $row) {
                [$name, $more] = $this->splitPackingText($row['text']);
                $trip->packingItems()->create(['category' => $row['category'], 'icon' => $row['icon'], 'text' => $name, 'description' => $more, 'sort' => $i]);
            }

            $trip->faqs()->delete();
            foreach ($d['faqs'] as $i => $row) {
                $trip->faqs()->create(['group_name' => $row['group'], 'question' => $row['question'], 'answer' => $row['answer'], 'sort' => $i]);
            }

            $trip->notices()->delete();
            $notices = $d['notices'];
            if ($d['different']) {
                array_unshift($notices, $d['different']);
            }
            foreach ($notices as $i => $row) {
                $trip->notices()->create(['title' => $row['title'], 'body' => $row['body'], 'sort' => $i]);
            }

            $sync = [];
            foreach ($d['gallery'] as $i => $row) {
                if ($m = MediaImporter::fromPath($row['path'], $row['alt'], true)) {
                    $sync[$m->id] = ['sort' => $i, 'role' => $i === 0 ? 'hero' : 'gallery'];
                }
            }
            $trip->galleryMedia()->sync($sync);

            // a group size table means group pricing; a single "USD x / person" means one Trip Price
            $hasTiers = ! empty($d['price_tiers']);
            $trip->update(['group_pricing' => $hasTiers || empty($d['price']), 'price_cents' => ! $hasTiers && ! empty($d['price']) ? $d['price'] * 100 : null]);
            $trip->priceTiers()->whereNull('departure_id')->delete();
            foreach ($d['price_tiers'] as $row) {
                $trip->priceTiers()->create(['min_pax' => $row['min_pax'], 'max_pax' => $row['max_pax'], 'price_cents' => $row['price'] * 100]);
            }

            foreach ($d['reviews'] as $i => $row) {
                $review = Review::updateOrCreate(['name' => $row['name'], 'title' => $row['title'], 'source' => 'tripadvisor'], [
                    'rating' => 5, 'body' => $row['body'], 'sort' => $i,
                ]);
                if (preg_match($this->tripPattern($d['title']), $row['title'].' '.$row['body'])) {
                    $review->trips()->syncWithoutDetaching([$trip->id]);
                }
            }

            foreach ($d['video_reviews'] as $i => $row) {
                $video = VideoReview::updateOrCreate(['youtube_url' => $row['youtube_url']], ['title' => $row['title'], 'thumbnail_media_id' => MediaImporter::fromPath($row['thumbnail'], $row['title'], true)?->id, 'sort' => $i]);
                $video->trips()->syncWithoutDetaching([$trip->id]);   // a video found on a trip's page is shown on that trip
            }
        });

        $this->info('Imported "'.$d['title'].'"');

        return self::SUCCESS;
    }

    /** Words that mark a review as being about this trip: the trip's first word and its initials ("Annapurna Base Camp Trek" -> annapurna, ABC). */
    private function tripPattern(string $title): string
    {
        $words = preg_split('/\s+/', trim($title));
        $initials = implode('', array_map(fn ($w) => mb_substr($w, 0, 1), array_slice($words, 0, 3)));

        return '/\b('.preg_quote($words[0], '/').'|'.preg_quote($initials, '/').')\b/i';
    }

    /** A long gear line becomes a short item name plus a description: "Glacier glasses - 100% UV protection..." */
    private function splitPackingText(string $full): array
    {
        $full = trim($full);
        if (mb_strlen($full) <= 120) {
            return [$full, null];
        }
        foreach ([' – ', ' - ', ': ', '. ', ', '] as $sep) {
            $pos = mb_strpos($full, $sep);
            if ($pos !== false && $pos >= 6 && $pos <= 110) {
                return [trim(mb_substr($full, 0, $pos), " .,:-–"), trim(mb_substr($full, $pos + mb_strlen($sep)))];
            }
        }
        $cut = mb_strrpos(mb_substr($full, 0, 100), ' ') ?: 100;

        return [trim(mb_substr($full, 0, $cut)), trim(mb_substr($full, $cut))];
    }

    private function iconFor(string $name): string
    {
        $k = strtolower($name);
        foreach (['accommodation' => 'accommodation', 'meal' => 'meals', 'transport' => 'transport', 'guide' => 'guide', 'permit' => 'permits', 'benefit' => 'benefits', 'admin' => 'admin'] as $word => $icon) {
            if (str_contains($k, $word)) {
                return $icon;
            }
        }

        return 'accommodation';
    }
}
