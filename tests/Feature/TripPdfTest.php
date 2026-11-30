<?php

namespace Tests\Feature;

use App\Models\Trip;
use App\Support\TripPdf;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\TestDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TripPdfTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_trip_downloads_as_a_pdf_and_unknown_or_draft_trips_do_not(): void
    {
        $this->seed([ReferenceDataSeeder::class, TestDataSeeder::class]);
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();

        $r = $this->get('/api/trips/langtang-valley-trek/pdf')->assertOk();
        $this->assertSame('application/pdf', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename="langtang-valley-trek-9-days.pdf"', $r->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $r->getContent());

        $this->get('/api/trips/nope/pdf')->assertNotFound();
        $trip->update(['status' => 'draft']);
        $this->get('/api/trips/langtang-valley-trek/pdf')->assertNotFound();
    }

    public function test_the_pdf_can_be_switched_off_per_trip(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $trip = \App\Models\Trip::published()->firstOrFail();

        $this->assertTrue($this->getJson("/api/trips/{$trip->slug}")->json('data.show_pdf'));
        $trip->update(['show_pdf' => false]);
        $this->assertFalse($this->getJson("/api/trips/{$trip->slug}")->json('data.show_pdf'));
        $this->get("/api/trips/{$trip->slug}/pdf")->assertNotFound();
    }

    public function test_the_distance_pdf_is_for_the_team_with_a_contact_footer_of_links(): void
    {
        $this->seed([ReferenceDataSeeder::class, TestDataSeeder::class]);
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        $trip->update(['show_distance' => false, 'elevation_profile' => []]);
        $this->get('/api/trips/langtang-valley-trek/distance')->assertNotFound();   // nothing to draw yet

        $trip->update(['show_distance' => true, 'distance_table' => [['day' => 'Day 1', 'start' => 'Syabrubesi', 'end' => 'Lama Hotel', 'distance_km' => 8, 'duration' => '5 hours', 'altitude_m' => 2470]]]);
        $r = $this->get('/api/trips/langtang-valley-trek/distance')->assertOk();
        $this->assertSame('application/pdf', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('langtang-valley-trek-distance.pdf', $r->headers->get('Content-Disposition'));
        foreach (['mailto:info@acethehimalaya.com', 'https://www.acethehimalaya.com', 'https://wa.me/9779851233710', 'https://wa.me/9779851102225'] as $link) {
            $this->assertStringContainsString($link, $r->getContent());
        }
        $this->get('/api/trips/nope/distance')->assertNotFound();
        $trip->update(['status' => 'draft']);
        $this->get('/api/trips/langtang-valley-trek/distance')->assertNotFound();
    }

    public function test_the_packing_list_pdf_is_for_the_team_and_has_the_contact_footer(): void
    {
        $this->seed([ReferenceDataSeeder::class, TestDataSeeder::class]);
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        $trip->packingItems()->delete();
        $this->get('/api/trips/langtang-valley-trek/packing-list')->assertNotFound();   // no packing list yet

        $trip->packingItems()->create(['category' => 'General (Essential Gear)', 'text' => 'Sleeping bag', 'quantity' => '1 pc', 'description' => 'Warm bag.', 'sort' => 0]);
        $r = $this->get('/api/trips/langtang-valley-trek/packing-list')->assertOk();
        $this->assertSame('application/pdf', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('langtang-valley-trek-packing-list.pdf', $r->headers->get('Content-Disposition'));
        $this->assertStringContainsString('mailto:info@acethehimalaya.com', $r->getContent());

        $html = view('pdf.trip-packing', ['t' => ['title' => 'Langtang Valley Trek'], 'intro' => '', 'note' => '', 'groups' => [['name' => 'General (Essential Gear)', 'icon_file' => null, 'note_html' => '', 'items' => [['text' => 'Sleeping bag', 'quantity' => '1 pc', 'description_html' => 'Warm bag.']]]]])->render();
        $this->assertStringContainsString('Langtang Valley Trek - Packing List', $html);
        $this->assertMatchesRegularExpression('#Sleeping bag</span> - 1 pc#', $html);   // the quantity is plain text after a dash, not a chip

        $this->get('/api/trips/langtang-valley-trek/packing')->assertOk();   // the short address, like /pdf and /distance
        $this->get('/api/trips/nope/packing-list')->assertNotFound();
        $trip->update(['status' => 'draft']);
        $this->get('/api/trips/langtang-valley-trek/packing-list')->assertNotFound();
    }

    public function test_the_text_is_cleaned_for_the_pdf(): void
    {
        $this->assertSame('<p>Hello</p>', TripPdf::clean('<p>Hello</p><p>&nbsp;</p><img src="x.jpg"><figure><img src="y.jpg"></figure><script>alert(1)</script>'));
    }

    public function test_downloads_are_rate_limited_cached_and_built_once(): void
    {
        $this->seed([ReferenceDataSeeder::class, TestDataSeeder::class]);

        // a browser or CDN may keep the file as long as our own copy
        $this->get('/api/trips/langtang-valley-trek/pdf')->assertOk()->assertHeader('Cache-Control', 'max-age=600, public');

        // a second download is served from the kept copy: the file is not rewritten
        $path = 'pdf-cache/trip-'.Trip::where('slug', 'langtang-valley-trek')->value('id').'.pdf';
        $first = \Illuminate\Support\Facades\Storage::disk('local')->lastModified($path);
        $body = $this->get('/api/trips/langtang-valley-trek/pdf')->getContent();
        $this->travel(5)->seconds();
        $this->assertSame(md5($body), md5($this->get('/api/trips/langtang-valley-trek/pdf')->getContent()));   // the very same file: nothing was rebuilt (a rebuild carries a new creation time)
        $this->assertSame($first, \Illuminate\Support\Facades\Storage::disk('local')->lastModified($path));

        // from one address: 10 a minute, then "too many requests"
        for ($i = 0; $i < 7; $i++) {
            $this->get('/api/trips/langtang-valley-trek/pdf')->assertOk();
        }
        $this->get('/api/trips/langtang-valley-trek/pdf')->assertStatus(429);
        $this->travel(61)->seconds();
        $this->get('/api/trips/langtang-valley-trek/pdf')->assertOk();
    }

    public function test_the_price_stands_before_what_is_included_and_again_at_the_end_with_the_trip_address(): void
    {
        $this->seed([ReferenceDataSeeder::class, TestDataSeeder::class]);
        $trip = $this->getJson('/api/trips/langtang-valley-trek')->assertOk()->json('data');
        $url = rtrim((string) config('app.frontend_url'), '/').'/trip/langtang-valley-trek/';
        $url = str_replace('//localhost', '//127.0.0.1', $url);

        $trip['inclusions'] = ['title' => 'Included', 'groups' => [['name' => 'Meals', 'html' => '<ul><li>All meals</li></ul>']], 'excludes' => ['title' => 'Not included', 'html' => '<ul><li>Flights</li></ul>']];
        $html = TripPdf::html($trip);

        $this->assertSame(2, substr_count($html, '<h2>Trip price</h2>'));   // before the inclusions, and where it always was (the end)
        $first = strpos($html, '<h2>Trip price</h2>');
        $this->assertLessThan(strpos($html, 'What is included and excluded'), $first);
        $this->assertGreaterThan(strpos($html, 'What is included and excluded'), strrpos($html, '<h2>Trip price</h2>'));

        $this->assertSame(1, substr_count($html, 'Book your trip here: <a href="'.$url.'">'.$url.'</a>'));
        $this->assertLessThan(strpos($html, 'What is included and excluded'), strpos($html, 'Book your trip here:'));   // right under the first price table
        $this->assertSame(1, substr_count($html, 'Ready to book the trip?'));
        $this->assertGreaterThan(strrpos($html, '<h2>Trip price</h2>'), strpos($html, 'Ready to book the trip?'));   // after the last price
        $this->assertStringEndsWith('</div>', rtrim($html));
        $this->assertSame(2, substr_count(substr($html, strpos($html, 'Ready to book the trip?')), $url));   // the link and its text
    }

    public function test_the_notes_of_the_itinerary_have_a_background_in_the_pdf(): void
    {
        $css = file_get_contents(resource_path('pdf/trip.css'));
        $this->assertStringContainsString('.tp-nb { background-color: #e8f0fe;', $css);
        $this->assertStringContainsString('.tp-nb.tp-warn { background-color: #fff3dc;', $css);

        // the note keeps its classes after the text is cleaned for the PDF, so the style reaches it
        $note = '<div class="tp-info tp-nb"><b><svg viewBox="0 0 24 24"><path d="M1 1"/></svg>Helicopter Option</b><div class="tp-nc"><p>You can fly back by helicopter.</p></div></div>';
        $clean = TripPdf::clean($note);
        $this->assertStringContainsString('class="tp-info tp-nb"', $clean);
        $this->assertStringContainsString('Helicopter Option', $clean);
        $this->assertStringNotContainsString('<svg', $clean);
    }
}
