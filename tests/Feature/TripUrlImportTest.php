<?php

namespace Tests\Feature;

use App\Filament\Resources\Trips\Pages\EditTrip;
use App\Filament\Resources\Trips\Pages\ListTrips;
use App\Models\Departure;
use App\Models\Trip;
use App\Models\User;
use App\Support\TripImport\HtmlCleaner;
use App\Support\TripImport\ImageFetcher;
use App\Support\TripImport\TripExtractor;
use App\Support\TripImport\UrlImport;
use Awcodes\Curator\Models\Media;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** "Import from current site": the trip pages in tests/Fixtures/old-site are real pages of the old site (different kinds of trip). */
class TripUrlImportTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = ['everest-base-camp-trek', 'arupokhari-school-volunteer-program', 'everest-base-camp-helicopter-tour', 'bhutan-motorcycle-tour', 'bhutan-biking', 'annapurna-circuit-biking', 'khopra-danda-trek'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        \App\Support\MediaImporter::reset();
        $this->seed(ReferenceDataSeeder::class);
        $this->fakeSite();
    }

    private function url(string $slug): string
    {
        return "https://www.acethehimalaya.com/trip/{$slug}/";
    }

    /** The old site: the trip pages of the fixtures, and a different small picture for every address in wp-content. */
    private function fakeSite(array $pages = self::PAGES): void
    {
        $map = [];
        foreach ($pages as $slug) {
            $map[$this->url($slug)] = Http::response(file_get_contents(base_path("tests/Fixtures/old-site/{$slug}.html")), 200, ['Content-Type' => 'text/html']);
        }
        $map['*acethehimalaya.com/wp-content/*'] = function (Request $r) {
            $im = imagecreatetruecolor(8, 8);
            $c = crc32($r->url());
            imagefill($im, 0, 0, imagecolorallocate($im, $c & 255, ($c >> 8) & 255, ($c >> 16) & 255));
            ob_start();
            imagepng($im);

            return Http::response(ob_get_clean(), 200, ['Content-Type' => 'image/png']);
        };
        $map['*'] = Http::response('', 404);
        Http::fake($map);
    }

    /** A new, empty Http: earlier fakes win over later ones, and the record of the requests starts again. */
    private function freshHttp(array $fakes): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake($fakes);
    }

    private function pictureRequests(): int
    {
        return Http::recorded(fn (Request $r) => str_contains($r->url(), '/wp-content/'))->count();
    }

    private function import(string $slug, array $args = []): Trip
    {
        return (new UrlImport)->run($this->url($slug), ...$args);
    }

    public function test_a_trip_is_imported_as_an_unpublished_draft_with_everything_the_page_has(): void
    {
        $trip = $this->import('everest-base-camp-trek');

        $this->assertSame('draft', $trip->status);
        $this->assertNull($trip->published_at);
        $this->assertSame('Everest Base Camp Trek', $trip->title);
        $this->assertSame($this->url('everest-base-camp-trek'), $trip->imported_from);
        $this->assertSame('Nepal', $trip->destination->name);
        $this->assertSame('Trekking in Nepal', $trip->activity->name);   // found from the page's breadcrumb
        $this->assertSame(14, $trip->duration_days);
        $this->assertSame(5555, $trip->max_altitude_m);
        $this->assertSame('Strenuous', $trip->difficulty_name);
        $this->assertSame('wetravel', $trip->booking_provider);
        $this->assertSame('66225435', $trip->wetravel_ref);
        $this->assertSame(14, $trip->itineraryDays()->count());
        $this->assertSame(4, $trip->priceTiers()->count());
        $this->assertSame(155000, $trip->priceTiers->first()->price_cents);
        $this->assertSame(83, $trip->faqs()->count());
        $this->assertGreaterThan(30, $trip->packingItems()->count());
        $this->assertCount(17, $trip->elevation_profile);
        $this->assertNotNull($trip->map_image_id);
        $this->assertNotNull($trip->card_image_id);
        $this->assertGreaterThan(3, $trip->galleryMedia()->count());
        $this->assertNotEmpty($trip->inclusion_groups);
        $this->assertNotEmpty($trip->exclusions);
        $this->assertNotEmpty($trip->notices);
        $this->assertNotNull($trip->itineraryDays->first()->summary);
        $this->assertNotEmpty($trip->itineraryDays->first()->photo_ids);

        $r = $trip->import_report;
        $this->assertSame(14, $r['found']['Itinerary days']);
        $this->assertGreaterThan(0, $r['images']['new']);
        $this->assertSame([], $r['images']['failed']);
        $this->assertNotEmpty($r['to_fill']);
    }

    public function test_the_facts_under_each_day_are_imported(): void
    {
        $trip = $this->import('everest-base-camp-trek');
        $days = $trip->itineraryDays->keyBy('day_no');

        // day 1: arrival, no meals
        $this->assertSame([['place' => 'Kathmandu', 'altitude_m' => 1400]], $days[1]->altitudes);
        $this->assertSame('Kathmandu', $days[1]->accommodation);
        $this->assertNull($days[1]->meal_options);

        // day 2: a flight, a drive and a trek, each with its duration, and the trekking distance
        $this->assertSame([['place' => 'Lukla', 'altitude_m' => 2840]], $days[2]->altitudes);
        $this->assertEquals(8.0, $days[2]->distance_km);
        $this->assertSame('Guesthouse', $days[2]->accommodation);
        $this->assertSame(['breakfast', 'lunch', 'dinner'], $days[2]->meal_options);
        $this->assertSame(['flight', 'drive', 'flight', 'trek'], array_column($days[2]->activities, 'type'));
        $this->assertSame('3-4 hrs', $days[2]->activities[3]['duration']);

        $this->assertEquals(12.3, $days[3]->distance_km);
        $this->assertSame([['type' => 'trek', 'duration' => '5-6 hrs']], $days[3]->activities);

        // every day but the last (the departure day has no overnight) has its overnight read
        $this->assertSame(0, $trip->itineraryDays()->where('day_no', '<', 14)->whereNull('accommodation')->count());
        $this->assertGreaterThan(10, $trip->itineraryDays()->whereNotNull('altitudes')->count());
    }

    public function test_good_to_know_comes_from_the_related_information_box_when_the_page_has_one(): void
    {
        $with = $this->import('everest-base-camp-trek');
        $this->assertSame(26, $with->notices()->count());   // one for each heading (h3) of the box
        $first = $with->notices->first();
        $this->assertNotSame('', trim($first->title));
        $this->assertStringNotContainsString('<h3', $first->body);
        $this->assertStringContainsString('<p>', $first->body);
        $this->assertStringContainsString('Embarking on the Everest Base Camp trek', $with->good_to_know_intro);   // the text before the first heading
        $this->assertSame('Good to know', $with->good_to_know_title);   // the section title keeps its default
        $this->assertNotContains('Our CSI with Sambhav Nepal', $with->notices->pluck('title')->all());
        $this->assertSame($with->notices->pluck('title')->all(), array_values(array_unique($with->notices->pluck('title')->all())));

        // a page without the box has no Good to know
        $without = $this->import('arupokhari-school-volunteer-program');
        $this->assertSame(0, $without->notices()->count());
        $this->assertNull($without->good_to_know_intro);
        $this->assertContains('Good to know', $without->import_report['empty']);
    }

    /** The notes written in Site settings > Notes (the migrations add these two to a site that has settings already). */
    private function siteNotes(): void
    {
        \App\Models\Setting::updateOrCreate(['key' => 'site_notes'], ['value' => [
            ['id' => 'helicopter-option', 'title' => 'Helicopter Option', 'style' => 'info', 'icon' => 'heli', 'full' => true, 'text' => '<p>You have the option to book a direct helicopter flight.</p>'],
            ['id' => 'pokhara-road-update', 'title' => 'Pokhara Road Update', 'style' => 'warn', 'icon' => 'info', 'full' => true, 'text' => '<p>Extensive road construction between Kathmandu and Pokhara.</p>'],
        ]]);
        \App\Support\TripImport\NoteMarkers::reset();
    }

    public function test_site_notes_are_placed_with_their_markers_where_the_old_page_has_the_same_notice(): void
    {
        $this->siteNotes();

        $ebc = $this->import('everest-base-camp-trek');
        $days = $ebc->itineraryDays->keyBy('day_no');
        $this->assertStringContainsString('<p>{{note:helicopter-option}}</p>', $days[2]->body);
        $this->assertStringContainsString('<p>{{note:helicopter-option}}</p>', $days[13]->body);
        $this->assertStringNotContainsString('Helicopter Option', $days[2]->body);   // the old notice text is gone: the note's text lives in Site settings
        $this->assertStringNotContainsString('USD 450', $days[2]->body);
        $this->assertStringContainsString('Lukla', $days[2]->body);   // the rest of the day is kept
        $this->assertStringContainsString('{{note:helicopter-option}}', implode('', $ebc->import_report['check']) ? implode('', $ebc->itineraryDays->pluck('body')->all()) : '');
        $this->assertStringContainsString('Site notes placed in the itinerary', implode(' | ', $ebc->import_report['check']));
        $this->assertStringContainsString('Helicopter Option × 2', implode(' | ', $ebc->import_report['check']));

        // the marker shows the site note on the trip page
        $html = \App\Support\ItineraryNotes::expand($days[2]->body);
        $this->assertStringContainsString('Helicopter Option', $html);

        // the road note, on a trip that goes through Pokhara
        $k = $this->import('khopra-danda-trek');
        $all = $k->itineraryDays->pluck('body')->implode('');
        $this->assertStringContainsString('{{note:pokhara-road-update}}', $all);
        $this->assertStringNotContainsString('extensive road construction', $all);

        // a notice that is not a site note is kept as it is
        $this->assertStringContainsString('<blockquote>', $ebc->itineraryDays->pluck('body')->implode(''));   // the "Note: pre-trip meeting..." notice
        $this->assertStringContainsString('pre-trip meeting', $ebc->itineraryDays->pluck('body')->implode(''));
    }

    public function test_a_site_note_that_is_not_in_settings_leaves_the_old_notice_untouched(): void
    {
        $this->siteNotes();
        \App\Models\Setting::where('key', 'site_notes')->update(['value' => collect(\App\Support\ItineraryNotes::all())->reject(fn ($n) => $n['id'] === 'helicopter-option')->values()->all()]);
        \App\Support\TripImport\NoteMarkers::reset();

        $t = $this->import('everest-base-camp-trek');

        $this->assertStringNotContainsString('{{note:helicopter-option}}', $t->itineraryDays->pluck('body')->implode(''));
        $this->assertStringContainsString('Helicopter Option', $t->itineraryDays->pluck('body')->implode(''));
    }

    public function test_bold_italic_and_links_of_the_old_page_are_kept_in_the_lists(): void
    {
        $trip = $this->import('everest-base-camp-trek');

        // highlights: the bold words stay bold
        $this->assertStringContainsString('<li>Embark on a journey to the base of mighty <strong>Mt. Everest – Everest Base Camp</strong>.</li>', $trip->highlights);
        $this->assertStringContainsString('<strong>Sagarmatha National Park</strong>', $trip->highlights);
        $this->assertStringContainsString('<li>Experience the thrilling Lukla flight', $trip->highlights);   // a plain point stays plain

        // inclusions and exclusions: links and italic notes
        $bike = $this->import('annapurna-circuit-biking');
        $this->assertMatchesRegularExpression('~<li>Twin-sharing/double accommodation in a 3-star hotel in Kathmandu and Pokhara for 1 night each including breakfast <em>\(Private room~', collect($bike->inclusion_groups)->pluck('items')->implode(''));
        $vol = $this->import('arupokhari-school-volunteer-program');
        $all = collect($vol->inclusion_groups)->pluck('items')->implode('').$vol->exclusions;
        $this->assertStringContainsString('<a href="/international-flights-to-nepal/">International flight</a> fare and airport departure tax', $all);
        $this->assertStringNotContainsString('acethehimalaya.com', $all);

        // packing: the item keeps its name and the bold italic note goes in the description
        $bag = $trip->packingItems->first(fn ($i) => str_starts_with($i->text, 'Four-season (zero degree) sleeping bag'));
        $this->assertSame('Four-season (zero degree) sleeping bag', $bag->text);
        $this->assertSame('<strong><em>(We have rental sleeping bags available for an additional USD 35)</em></strong>', $bag->description);

        // <b> and <i> are bold and italic too
        $c = new \App\Support\TripImport\HtmlCleaner(new \App\Support\TripImport\OldPage('<div id="x"><p><b>Bold</b> and <i>italic</i> and <span style="font-weight: 400">plain</span></p></div>'));
        $page = new \App\Support\TripImport\OldPage('<div id="x"><p><b>Bold</b> and <i>italic</i> and <span style="font-weight: 400">plain</span></p></div>');
        $this->assertSame('<p><strong>Bold</strong> and <em>italic</em> and plain</p>', $c->clean($page->one('#x')));
    }

    public function test_day_facts_in_other_forms_are_read(): void
    {
        $p = fn (array $lines, string $trip = 'Some Trek') => \App\Support\TripImport\DaySpecs::parse(array_map(fn ($l) => ['kind' => $l[0], 'text' => $l[1]], $lines), $trip);

        $r = $p([['altitude', 'Max. Altitude: Marpha (2,670 m), Muktinath (3,760 m), & Lupra Valley (2,740 m)'], ['duration', 'Duration: 4 hours drive (140 km / 87 mi)'], ['overnight', 'Overnight at Hotel Yak & Yeti or a Similar-Class Hotel.'], ['meals', 'Breakfast and farewell dinner included']]);
        $this->assertSame(['Marpha', 'Muktinath', 'Lupra Valley'], array_column($r['altitudes'], 'place'));
        $this->assertSame([2670, 3760, 2740], array_column($r['altitudes'], 'altitude_m'));
        $this->assertSame([['type' => 'drive', 'duration' => '4 hours']], $r['activities']);
        $this->assertEquals(140.0, $r['driving_distance_km']);
        $this->assertNull($r['distance_km']);
        $this->assertSame('Hotel Yak & Yeti or a Similar-Class Hotel', $r['accommodation']);
        $this->assertSame(['breakfast', 'dinner', 'farewell_dinner'], $r['meal_options']);

        $r = $p([['duration', 'Duration: Distance: 40 km, 4-5 hrs ride']], 'Annapurna Circuit Biking');
        $this->assertEquals(40.0, $r['distance_km']);
        $this->assertSame([['type' => 'bike', 'duration' => '4-5 hrs']], $r['activities']);
        $this->assertSame('motorbike', $p([['duration', 'Duration: 5 hrs ride']], 'Bhutan Motorcycle Tour')['activities'][0]['type']);

        $r = $p([['duration', 'Duration: 5-6 hrs']], 'Kathmandu Heritage Tour');   // no activity named: the kind of the trip
        $this->assertSame([['type' => 'tour', 'duration' => '5-6 hrs']], $r['activities']);
        $this->assertSame('trek', $p([['duration', 'Duration: 5-6 hrs']], 'Langtang Valley Trek')['activities'][0]['type']);

        $r = $p([['altitude', 'Max. Altitude: 1,400 m / 4,593 ft'], ['duration', 'Duration: 45 minutes’ drive, 4-5 hrs hike']]);
        $this->assertSame([['place' => '', 'altitude_m' => 1400]], $r['altitudes']);
        $this->assertSame([['type' => 'drive', 'duration' => '45 minutes'], ['type' => 'hike', 'duration' => '4-5 hrs']], $r['activities']);

        $r = $p([['meals', 'Meals not included'], ['overnight', 'Overnight in Kathmandu.']]);
        $this->assertNull($r['meal_options']);
        $this->assertSame('Kathmandu', $r['accommodation']);
        $this->assertSame([], $p([])['activities']);
    }

    public function test_links_to_the_current_site_become_paths_and_other_links_stay(): void
    {
        $this->assertSame('/namche-bazaar/', HtmlCleaner::path('https://www.acethehimalaya.com/namche-bazaar/'));
        $this->assertSame('/namche-bazaar/', HtmlCleaner::path('http://acethehimalaya.com/namche-bazaar/'));
        $this->assertSame('/namche-bazaar/?a=1#x', HtmlCleaner::path('//www.acethehimalaya.com/namche-bazaar/?a=1#x'));
        $this->assertSame('/', HtmlCleaner::path('https://www.acethehimalaya.com'));
        $this->assertSame('/nepal/voluntourism-nepal/', HtmlCleaner::path('/nepal/voluntourism-nepal/'));
        $this->assertSame('https://www.sambhavnepal.org/', HtmlCleaner::path('https://www.sambhavnepal.org/'));
        $this->assertSame('https://www.acethehimalaya.com.evil.com/x', HtmlCleaner::path('https://www.acethehimalaya.com.evil.com/x'));
        $this->assertNull(HtmlCleaner::path('javascript:alert(1)'));
        $this->assertNull(HtmlCleaner::path('#tabEquipments'));

        $internal = 0;
        foreach (self::PAGES as $slug) {
            $trip = $this->import($slug);
            $html = collect([$trip->overview, $trip->exclusions, $trip->packing_intro, $trip->good_to_know_intro])
                ->merge($trip->itineraryDays->pluck('body'))->merge($trip->faqs->pluck('answer'))->merge($trip->notices->pluck('body'))->implode("\n");
            $this->assertStringNotContainsString('acethehimalaya.com', $html, "{$slug}: a link kept its full address");
            $this->assertDoesNotMatchRegularExpression('~href="(?:javascript|#)~', $html);
            $internal += preg_match_all('~href="/[^"]*"~', $html);
            $this->assertSame($trip->import_report['internal_links'], array_values(array_unique($trip->import_report['internal_links'])));
        }
        $this->assertGreaterThan(5, $internal);
    }

    public function test_pictures_already_in_the_library_are_not_downloaded_again(): void
    {
        $first = $this->import('everest-base-camp-trek');
        $downloads = $this->pictureRequests();
        $this->assertGreaterThan(5, $downloads);
        $media = Media::count();

        // the same page imported again as another trip (the first one is deleted for good): every picture is found
        $first->forceDelete();
        $this->freshHttp([]);
        $this->fakeSite();
        \App\Support\MediaImporter::reset();
        $second = $this->import('everest-base-camp-trek');

        $this->assertSame(0, $this->pictureRequests(), 'a picture was downloaded twice');
        $this->assertSame($media, Media::count());
        $this->assertSame(0, $second->import_report['images']['new']);
        $this->assertGreaterThan(5, $second->import_report['images']['reused']);
        $this->assertNotNull($second->map_image_id);
    }

    public function test_a_picture_that_the_library_has_under_the_same_folder_and_name_is_reused_without_a_request(): void
    {
        Storage::disk('public')->put('2024/12/airport-arrival-2.jpg', 'x');
        $m = Media::unguarded(fn () => Media::create(['disk' => 'public', 'directory' => '2024/12', 'visibility' => 'public', 'name' => 'airport-arrival-2', 'path' => '2024/12/airport-arrival-2.jpg', 'ext' => 'jpg', 'type' => 'image/jpeg', 'size' => 1, 'alt' => 'x', 'title' => 'x', 'caption' => 'x']));

        $found = (new ImageFetcher)->media('https://www.acethehimalaya.com/wp-content/uploads/2024/12/airport-arrival-2-300x200.jpg');   // a resized copy: the original is what counts
        $this->assertSame($m->id, $found->id);
        $this->assertSame(0, $this->pictureRequests());
        $this->assertSame('https://www.acethehimalaya.com/wp-content/uploads/2024/12/airport-arrival-2.jpg', $m->fresh()->source_url);
    }

    public function test_the_same_picture_under_another_name_is_found_by_its_content(): void
    {
        $url = 'https://www.acethehimalaya.com/wp-content/uploads/2023/05/photo-a.jpg';
        $base = Media::count();
        $a = (new ImageFetcher)->media($url);
        $this->assertNotNull($a);
        // another address that serves exactly the same file
        $same = file_get_contents(Storage::disk('public')->path($a->path));
        $this->freshHttp(['*photo-b.png' => Http::response($same, 200), '*' => Http::response('', 404)]);
        \App\Support\MediaImporter::reset();
        $b = (new ImageFetcher)->media('https://www.acethehimalaya.com/wp-content/uploads/2023/05/photo-b.png');

        $this->assertSame($a->id, $b->id);
        $this->assertSame($base + 1, Media::count());
        $this->assertCount(1, Storage::disk('public')->allFiles());   // the copy was removed
    }

    public function test_pictures_come_into_the_year_and_month_folder_of_the_old_site(): void
    {
        $m = (new ImageFetcher)->media('https://www.acethehimalaya.com/wp-content/uploads/2022/03/My%20Photo%20(1).JPG');
        $this->assertSame('2022/03/my-photo-1.jpg', $m->path);
    }

    public function test_pictures_of_other_sites_and_non_pictures_are_not_taken(): void
    {
        $base = Media::count();
        $this->freshHttp(['*' => Http::response('<html>not found</html>', 200)]);
        $this->assertNull((new ImageFetcher)->media('https://example.com/a.jpg'));
        $this->assertNull((new ImageFetcher)->media('https://www.acethehimalaya.com/wp-content/uploads/2022/03/page.jpg'));   // the answer is a web page
        $this->assertSame($base, Media::count());
    }

    public function test_a_trip_that_already_exists_has_its_content_replaced_in_place(): void
    {
        $trip = $this->import('everest-base-camp-trek');
        $trip->update(['summary' => 'My own text', 'status' => 'published', 'published_at' => '2026-01-05 10:00:00']);
        $trip->itineraryDays()->first()->update(['title' => 'Edited day']);
        $departures = Departure::count();

        $again = $this->import('everest-base-camp-trek');

        $this->assertSame($trip->id, $again->id, 'the same trip, not a copy');
        $this->assertSame(1, Trip::withTrashed()->count());
        $this->assertNotSame('My own text', $again->summary);
        $this->assertNotSame('Edited day', $again->itineraryDays()->orderBy('sort')->first()->title);
        $this->assertSame(14, $again->itineraryDays()->count());
        $this->assertSame('published', $again->status, 'a published trip stays published');
        $this->assertSame('2026-01-05 10:00:00', $again->published_at->format('Y-m-d H:i:s'));
        $this->assertSame($departures, Departure::count());
        $this->assertStringContainsString('already here', implode(' ', (array) $again->import_report['check']));
    }

    public function test_a_trip_that_was_deleted_comes_back_as_a_draft_with_the_new_content(): void
    {
        $trip = $this->import('everest-base-camp-trek');
        $trip->update(['status' => 'published']);
        $trip->delete();   // in the trash

        $again = $this->import('everest-base-camp-trek');

        $this->assertSame($trip->id, $again->id, 'restored, not created again');
        $this->assertFalse($again->trashed());
        $this->assertSame(1, Trip::withTrashed()->count());
        $this->assertSame(14, $again->itineraryDays()->count());
        $this->assertSame('draft', $again->status);
        $this->assertNull($again->published_at);
    }

    public function test_a_deleted_trip_with_bookings_is_restored_and_keeps_them(): void
    {
        $trip = $this->import('arupokhari-school-volunteer-program');
        \App\Models\Booking::create([
            'reference' => 'ATH-T1', 'trip_id' => $trip->id, 'provider' => 'hbl', 'pax' => 2, 'lead_name' => 'Anna Keller', 'lead_email' => 'anna@example.com',
            'total_cents' => 305000, 'deposit_cents' => 61000, 'snapshot' => ['trip' => 'x'], 'terms_accepted_at' => now(), 'terms_accepted_ip' => '203.0.113.9',
        ]);
        $trip->delete();

        $again = $this->import('arupokhari-school-volunteer-program');

        $this->assertSame($trip->id, $again->id);
        $this->assertFalse($again->trashed());
        $this->assertSame(1, \App\Models\Booking::where('trip_id', $again->id)->count(), 'the booking still belongs to the trip');
    }

    public function test_only_trip_pages_of_the_current_site_are_accepted(): void
    {
        foreach (['https://example.com/trip/x/', 'https://www.acethehimalaya.com.evil.com/trip/x/', 'https://www.acethehimalaya.com/blog/x/', 'https://www.acethehimalaya.com/trip/', 'ftp://www.acethehimalaya.com/trip/x/', 'not a url', 'http://localhost:8000/trip/x/'] as $bad) {
            try {
                TripExtractor::normalizeUrl($bad);
                $this->fail("{$bad} should be refused");
            } catch (\RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame($this->url('x-y'), TripExtractor::normalizeUrl(' http://acethehimalaya.com/trip/X-Y?utm=1 '));
    }

    public function test_a_missing_page_and_a_page_that_is_not_a_trip_give_clear_messages(): void
    {
        try {
            (new UrlImport)->run($this->url('no-such-trip'));
            $this->fail();
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('not found', $e->getMessage());
        }

        $this->freshHttp(['*' => Http::response('<html><body><h2>Hello</h2></body></html>', 200)]);
        try {
            (new UrlImport)->run($this->url('other'));
            $this->fail();
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('does not look like a trip page', $e->getMessage());
        }
        $this->freshHttp(['*' => Http::response('boom', 500)]);
        try {
            (new UrlImport)->run($this->url('other'));
            $this->fail();
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('error', $e->getMessage());
        }
        $this->assertSame(0, Trip::count());
    }

    public function test_other_kinds_of_trip_import_without_the_parts_they_do_not_have(): void
    {
        // a volunteer programme: no route map, no elevation chart
        $v = $this->import('arupokhari-school-volunteer-program');
        $this->assertSame('Voluntourism in Nepal', $v->activity->name);
        $this->assertNull($v->map_image_id);
        $this->assertNull($v->elevation_profile);
        $this->assertSame(103000, $v->price_cents);
        $this->assertFalse((bool) $v->group_pricing);
        $this->assertContains('Elevation profile', $v->import_report['empty']);

        // a one-day helicopter tour
        $h = $this->import('everest-base-camp-helicopter-tour');
        $this->assertSame(1, $h->itineraryDays()->count());
        $this->assertSame('Day Trips in Nepal', $h->activity->name);

        // a Bhutan tour with three group sizes, in another destination
        $b = $this->import('bhutan-motorcycle-tour');
        $this->assertSame('Bhutan', $b->destination->name);
        $this->assertSame('Motorcycling in Bhutan', $b->activity->name);
        $this->assertSame(3, $b->priceTiers()->count());
        $this->assertTrue((bool) $b->group_pricing);

        // no price on the page: nothing is made up
        $bb = $this->import('bhutan-biking');
        $this->assertNull($bb->price_cents);
        $this->assertSame(0, $bb->priceTiers()->count());
        $this->assertContains('Price', $bb->import_report['empty']);
        $this->assertSame('Cycling and Mountain Biking in Bhutan', $bb->activity->name);

        // one price per person and an elevation chart
        $a = $this->import('annapurna-circuit-biking');
        $this->assertSame(220000, $a->price_cents);
        $this->assertCount(15, $a->elevation_profile);
        $this->assertSame('Besisahar', $a->elevation_profile[1]['label']);   // no stray non-breaking space

        $this->assertSame(5, Trip::where('status', 'draft')->count());   // (the Khopra Danda page is used by its own test)
        $this->assertSame(0, Trip::where('status', 'published')->count());
    }

    public function test_the_destination_and_activity_chosen_in_the_form_win_over_the_page(): void
    {
        $dest = \App\Models\Destination::where('name', 'Bhutan')->first();
        $act = \App\Models\Activity::where('destination_id', $dest->id)->first();
        $region = \App\Models\Region::first() ?? \App\Models\Region::create(['name' => 'Test Region', 'slug' => 'test-region']);

        $t = $this->import('everest-base-camp-trek', [$dest->id, $act->id, [$region->id]]);

        $this->assertSame($dest->id, $t->destination_id);
        $this->assertSame($act->id, $t->activity_id);
        $this->assertSame([$region->id], $t->regions->pluck('id')->all());
    }

    public function test_text_keeps_accents_and_dashes(): void
    {
        $t = $this->import('everest-base-camp-trek');
        $all = $t->overview.$t->itineraryDays->pluck('body')->implode('').$t->faqs->pluck('answer')->implode('').$t->notices->pluck('body')->implode('');
        $this->assertStringNotContainsString('â€', $all, 'text was read in the wrong character set');
        $this->assertStringNotContainsString('Ã', $all);
        $this->assertMatchesRegularExpression('/[’–]/u', $all);
    }

    public function test_the_trips_already_on_the_site_do_not_change_and_departures_are_untouched(): void
    {
        $existing = Trip::create(['title' => 'EBC Trek with Helicopter Return', 'slug' => 'ebc-trek-with-helicopter-return', 'destination_id' => \App\Models\Destination::first()->id, 'duration_days' => 12, 'status' => 'published']);
        $before = $existing->fresh()->toArray();

        $t = $this->import('everest-base-camp-trek');

        $this->assertSame($before, $existing->fresh()->toArray());
        $this->assertContains($existing->id, $t->relatedTrips->pluck('id')->all(), 'a related trip that is on this site is linked');
        $this->assertSame(2, Trip::count());
    }

    public function test_the_import_button_creates_the_draft_and_the_review_can_be_closed(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');

        Livewire::test(ListTrips::class)
            ->callAction('import-from-site', ['url' => $this->url('arupokhari-school-volunteer-program')])
            ->assertHasNoActionErrors()
            ->assertRedirect();

        $trip = Trip::firstOrFail();
        $this->assertSame('draft', $trip->status);
        $this->assertNotNull($trip->import_report);

        // the same address again: the trip's content is replaced (not refused, not copied)
        Livewire::test(ListTrips::class)
            ->callAction('import-from-site', ['url' => $this->url('arupokhari-school-volunteer-program')])
            ->assertNotified('Trip content replaced')
            ->assertRedirect();
        $this->assertSame(1, Trip::withTrashed()->count());
        $this->assertSame($trip->id, Trip::firstOrFail()->id);

        Livewire::test(ListTrips::class)->assertTableColumnStateSet('import_report', 'To review', $trip)->filterTable('to_review')->assertCanSeeTableRecords([$trip]);

        $page = Livewire::test(EditTrip::class, ['record' => $trip->id]);
        $page->assertSuccessful()->assertActionVisible('import-review');
        $page->mountAction('import-review')->assertActionMounted('import-review');
        $html = view('filament.trip-import-report', ['report' => $trip->import_report, 'trip' => $trip])->render();   // the pop-up's text
        $this->assertStringContainsString('Imported from', $html);
        $this->assertStringContainsString('Check these', $html);
        $this->assertStringContainsString('Found and imported', $html);
        $this->assertStringContainsString('draft', $html);
        $page->callMountedAction();
        $this->assertNull($trip->fresh()->import_report);
        Livewire::test(EditTrip::class, ['record' => $trip->id])->assertActionHidden('import-review');
    }

    public function test_a_wrong_address_is_refused_in_the_form(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');

        Livewire::test(ListTrips::class)
            ->callAction('import-from-site', ['url' => 'https://example.com/trip/x/'])
            ->assertNotified('The trip was not imported');
        $this->assertSame(0, Trip::count());
    }

    public function test_the_command_can_read_a_page_too_and_still_loads_json_files(): void
    {
        $this->artisan('trips:import', ['--url' => $this->url('bhutan-biking'), '--activity' => 'motorcycling-in-bhutan', '--destination' => 'Bhutan', '--draft' => true])->assertExitCode(0);
        $t = Trip::where('slug', 'bhutan-biking')->firstOrFail();
        $this->assertSame('draft', $t->status);
        $this->assertGreaterThan(0, $t->itineraryDays()->count());
    }
}
