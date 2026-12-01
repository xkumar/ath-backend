<?php

namespace App\Support\TripImport;

use App\Models\Activity;
use App\Models\Destination;
use App\Models\Region;
use App\Models\Review;
use App\Models\Trip;
use App\Models\VideoReview;
use App\Support\BestSeason;
use Awcodes\Curator\Models\Media;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Saves a trip read by TripExtractor (or loaded from a database/imports JSON file) as a trip with its itinerary, price tiers,
 * FAQs, packing list and the rest. Pictures come through `$media`, which turns an address or path into a library entry.
 */
final class TripImporter
{
    private const LEVELS = ['Easy' => 1, 'Moderate' => 2, 'Challenging' => 3, 'Strenuous' => 4, 'Extreme' => 5];

    /** @param Closure(?string, ?string): ?Media $media */
    public function __construct(private Closure $media) {}

    /** Finds the destination and the activity the old page names in its breadcrumb ("Nepal > Trekking in Nepal"). */
    public static function place(array $d): array
    {
        $dest = null;
        foreach (array_filter([$d['breadcrumb']['destination'] ?? null, $d['facts']['Country']['value'] ?? null]) as $name) {
            if ($dest = Destination::whereRaw('lower(name) = ?', [Str::lower(trim($name))])->first()) {
                break;
            }
        }
        $activity = null;
        $label = trim((string) ($d['breadcrumb']['activity'] ?? ''));
        if ($dest && $label !== '') {
            $words = fn (string $s) => collect(preg_split('/[^a-z0-9]+/', Str::lower($s), -1, PREG_SPLIT_NO_EMPTY))
                ->reject(fn ($w) => in_array($w, ['in', 'and', 'the', 'of', 'trips', 'trip', 'tour', 'tours', 'nepal', 'bhutan', 'tibet'], true))
                ->map(fn ($w) => substr($w, 0, 6))->unique();   // "Voluntourism Trips" ~ "Voluntourism in Nepal", "Cycling" ~ "Cyclist"
            $want = $words($label);
            $best = 0;
            foreach (Activity::where('destination_id', $dest->id)->where('is_active', true)->get() as $a) {
                $score = $want->intersect($words($a->name))->count();
                if ($score > $best) {
                    [$best, $activity] = [$score, $a];
                }
            }
        }

        return [$dest, $activity];
    }

    /**
     * @param  array{status?: string, update?: bool, provider?: ?string, regions?: list<int|string>}  $o  `update`: replace the content of a trip that already exists (the command line); `replace`: the same for the admin's import button; otherwise it must be new
     * @param  array<string, mixed>  $extra  more columns for the trip (import_report...)
     */
    public function import(array $d, Destination $destination, ?Activity $activity, array $o = [], array $extra = []): Trip
    {
        $f = fn (string $k) => $d['facts'][$k]['value'] ?? null;
        $slug = Str::slug($d['slug'] ?? $d['title'] ?? '');
        if ($slug === '' || blank($d['title'] ?? null)) {
            throw new RuntimeException('The trip has no title.');
        }
        if (empty($o['update']) && empty($o['replace']) && ($old = Trip::withTrashed()->where('slug', $slug)->first())) {
            throw new RuntimeException("A trip with the address /trip/{$slug}/ already exists (\"{$old->title}\"). Open it from the list, or change its address first.");
        }

        $days = collect($d['itinerary'] ?? []);
        $duration = (int) $f('Duration') ?: (int) ($days->max('day_no') ?: 1);
        $media = $this->media;
        $status = ($o['status'] ?? 'draft') === 'published' ? 'published' : 'draft';
        $provider = array_key_exists('provider', $o) ? $o['provider'] : (empty($d['wetravel_uuid']) ? null : 'wetravel');

        return DB::transaction(function () use ($d, $f, $destination, $activity, $days, $duration, $media, $status, $provider, $o, $extra, $slug) {
            $trip = Trip::updateOrCreate(['slug' => $slug], array_merge([
                'title' => $d['title'],
                'destination_id' => $destination->id,
                'activity_id' => $activity?->id,
                'difficulty_name' => $f('Difficulty') ?: null,
                'difficulty_level' => self::LEVELS[$f('Difficulty')] ?? null,
                'activity_label' => $f('Activity') ?: null,
                'accommodation_tip' => $d['facts']['Accomodation']['tip'] ?? null,
                'meals_tip' => $d['facts']['Meals']['tip'] ?? null,
                'difficulty_note' => $d['facts']['Difficulty']['tip'] ?? null,
                'duration_days' => $duration,
                'max_altitude_m' => self::metres($f('Max. altitude')),
                'best_months' => BestSeason::parse($f('Best season')) ?: null,
                'accommodation' => $f('Accomodation') ?: null,
                'meals' => $f('Meals') ?: null,
                'start_place' => $f('Start/End Point') ?: null,
                'end_place' => $f('Start/End Point') ?: null,
                'summary' => ($d['lead'] ?? '') ?: null,
                'overview' => ($d['overview_html'] ?? '') ?: null,
                'highlights' => ! empty($d['highlights_html']) ? '<ul>'.collect($d['highlights_html'])->map(fn ($h) => '<li>'.$h.'</li>')->implode('').'</ul>' : (! empty($d['highlights']) ? $this->list($d['highlights']) : null),   // with the page's bold, italic and links when it has them
                'booking_provider' => $provider,
                'wetravel_ref' => $d['wetravel_uuid'] ?? null,
                'inclusions_title' => ($d['inclusions_title'] ?? '') ?: null,
                'packing_intro' => ($d['packing_intro'] ?? '') ?: null,
                'good_to_know_intro' => ($d['good_to_know_intro'] ?? '') ?: null,
                'map_image_id' => $media($d['map_image'] ?? null, $d['title'].' route map')?->id,
                'map_file_id' => $media($d['map_file'] ?? null, $d['title'].' map')?->id,
                'elevation_profile' => ! empty($d['elevation']) ? $d['elevation'] : null,
                'video_url' => $d['video_url'] ?? null,
                'video_title' => $d['video_title'] ?? null,
                'card_image_id' => $media($d['card_image'] ?? null, $d['gallery'][0]['alt'] ?? $d['title'])?->id,
                'seo' => ! empty(array_filter((array) ($d['seo'] ?? []))) ? $d['seo'] : null,
                'status' => $status,
                'published_at' => $status === 'published' ? now() : null,
            ], $extra));

            foreach ((array) ($o['regions'] ?? []) as $region) {
                $r = is_int($region) ? Region::find($region) : Region::firstOrCreate(['slug' => Str::slug($region)], ['name' => $region]);
                if ($r) {
                    $trip->regions()->syncWithoutDetaching([$r->id]);
                }
            }

            // the content is replaced, so the command can be run again on the same trip
            $trip->itineraryDays()->delete();
            foreach ($days->values() as $i => $day) {
                [$body] = NoteMarkers::apply($day['body'] ?? null);   // "Helicopter Option", "Pokhara Road Update"... become the site notes' markers
                $facts = ! empty($day['specs']) ? DaySpecs::parse($day['specs'], $d['title'].' '.($f('Activity') ?? '')) : null;
                $trip->itineraryDays()->create([
                    'day_no' => $day['day_no'], 'title' => $day['title'], 'summary' => ($day['summary_html'] ?? null) ?: ($day['summary'] ?? null), 'body' => $body ?: null,
                    'photo_ids' => array_values(array_filter(array_map(fn ($p) => $media($p['path'] ?? null, $p['alt'] ?? null)?->id, $day['photos'] ?? []))), 'sort' => $i,
                ] + ($facts ? [
                    'altitudes' => $facts['altitudes'], 'activities' => $facts['activities'] ?: null, 'distance_km' => $facts['distance_km'], 'driving_distance_km' => $facts['driving_distance_km'],
                    'accommodation' => $facts['accommodation'], 'meal_options' => $facts['meal_options'],
                ] : []));
            }

            $groups = collect($d['inclusions'] ?? [])->where('kind', 'included')->groupBy(fn ($r) => $r['group'] ?: 'General');
            $excluded = collect($d['inclusions'] ?? [])->where('kind', 'excluded');
            $trip->update([
                'inclusion_groups' => $groups->isNotEmpty() ? $groups->map(fn ($rows, $name) => ['name' => $name, 'icon' => $this->iconFor($name), 'items' => $this->richList($rows)])->values()->all() : null,
                'exclusions' => $excluded->isNotEmpty() ? $this->richList($excluded) : null,
            ]);

            $trip->packingItems()->delete();
            foreach (array_values($d['packing'] ?? []) as $i => $row) {
                [$name, $more] = $this->packingParts($row);
                $trip->packingItems()->create(['category' => $row['category'] ?: 'Packing list', 'icon' => $row['icon'] ?? null, 'text' => $name, 'description' => $more, 'sort' => $i]);
            }

            $trip->faqs()->delete();
            foreach (array_values($d['faqs'] ?? []) as $i => $row) {
                $trip->faqs()->create(['group_name' => $row['group'] ?: null, 'question' => $row['question'], 'answer' => $row['answer'] ?? '', 'sort' => $i]);
            }

            $trip->notices()->delete();
            $notices = array_values($d['notices'] ?? []);
            if (! empty($d['different']) && ! empty($o['update'])) {   // the community box is not part of "Good to know" when a page is imported from the site
                array_unshift($notices, $d['different']);
            }
            foreach ($notices as $i => $row) {
                $trip->notices()->create(['title' => $row['title'], 'body' => ($row['body'] ?? '') ?: null, 'sort' => $i]);
            }

            $sync = [];
            foreach (array_values($d['gallery'] ?? []) as $i => $row) {
                if (($m = $media($row['path'] ?? null, $row['alt'] ?? null)) && ! isset($sync[$m->id])) {
                    $sync[$m->id] = ['sort' => count($sync), 'role' => count($sync) === 0 ? 'hero' : 'gallery'];
                }
            }
            $trip->galleryMedia()->sync($sync);

            // a group size table means group pricing; a single "USD x / person" means one Trip Price
            $hasTiers = ! empty($d['price_tiers']);
            $trip->update(['group_pricing' => $hasTiers || empty($d['price']), 'price_cents' => ! $hasTiers && ! empty($d['price']) ? $d['price'] * 100 : null]);
            $trip->priceTiers()->whereNull('departure_id')->delete();
            foreach ($d['price_tiers'] ?? [] as $row) {
                $trip->priceTiers()->create(['min_pax' => $row['min_pax'], 'max_pax' => $row['max_pax'], 'price_cents' => $row['price'] * 100]);
            }

            foreach ($d['reviews'] ?? [] as $i => $row) {
                $key = ['name' => $row['name'], 'title' => $row['title'], 'source' => 'tripadvisor'];
                $vals = ['rating' => 5, 'body' => $row['body'], 'sort' => $i];
                // a review that is already here is not rewritten when a trip is imported from the site (it may have been edited)
                $review = ! empty($o['update']) ? Review::updateOrCreate($key, $vals) : Review::firstOrCreate($key, $vals);
                if (preg_match($this->tripPattern($d['title']), $row['title'].' '.$row['body'])) {
                    $review->trips()->syncWithoutDetaching([$trip->id]);
                }
            }
            foreach ($d['video_reviews'] ?? [] as $i => $row) {
                $vals = ['title' => $row['title'], 'thumbnail_media_id' => $media($row['thumbnail'] ?? null, $row['title'])?->id, 'sort' => $i];
                $video = ! empty($o['update']) ? VideoReview::updateOrCreate(['youtube_url' => $row['youtube_url']], $vals) : VideoReview::firstOrCreate(['youtube_url' => $row['youtube_url']], $vals);
                $video->trips()->syncWithoutDetaching([$trip->id]);   // a video found on a trip's page is shown on that trip
            }

            // the "you may also like" trips that are already on this site
            $related = [];
            foreach ($d['related'] ?? [] as $row) {
                $other = Trip::where('slug', basename(rtrim((string) parse_url($row['url'] ?? '', PHP_URL_PATH), '/')))->where('id', '!=', $trip->id)->value('id');
                if ($other) {
                    $related[$other] = ['sort' => count($related)];
                }
            }
            if ($related || ! empty($o['update'])) {
                $trip->relatedTrips()->sync($related);
            }

            return $trip->fresh();
        });
    }

    private function list(iterable $items): string
    {
        return '<ul>'.collect($items)->map(fn ($x) => '<li>'.e($x).'</li>')->implode('').'</ul>';
    }

    /** A list of points with the bold, italic and links of the old page (`html`), or the plain text when a point has none. */
    private function richList(iterable $rows): string
    {
        return '<ul>'.collect($rows)->map(fn ($r) => '<li>'.(($r['html'] ?? null) ?: e($r['text'])).'</li>')->implode('').'</ul>';
    }

    /** A gear line as the item name and its short description. A line with formatted words (a bold note in brackets...) keeps them in the description. */
    private function packingParts(array $row): array
    {
        $html = $row['html'] ?? null;
        if ($html && preg_match('~<(?:strong|em|a)\b~', $html, $m, PREG_OFFSET_CAPTURE)) {
            $before = trim(html_entity_decode(strip_tags(substr($html, 0, $m[0][1])), ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t-–:,.");
            $rest = trim(substr($html, $m[0][1]));
            if (mb_strlen($before) >= 3 && mb_strlen($before) <= 120) {
                return [$before, $rest];   // "Four-season sleeping bag" + "<strong><em>(We have rental sleeping bags...)</em></strong>"
            }
        }

        return $this->splitPackingText($row['text']);
    }

    /** "5,555 m (18,192 ft)" -> 5555; "18,192 ft" -> 5545; nothing when there is no number. */
    private static function metres(?string $text): ?int
    {
        if (! $text || ! preg_match('/\d[\d,.]*/', $text, $m)) {
            return null;
        }
        $n = (float) str_replace(',', '', $m[0]);

        return (int) round((preg_match('/\b(ft|feet)\b/i', $text) && ! preg_match('/\d\s*(m|metres?|meters?)\b/i', $text)) ? $n * 0.3048 : $n) ?: null;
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
