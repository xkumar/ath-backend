<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Review;
use App\Models\Setting;
use App\Models\Trip;
use App\Models\VideoReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TripPageSectionsTest extends TestCase
{
    use RefreshDatabase;

    private function trip(string $slug = 'ebc'): Trip
    {
        $dest = Destination::firstOrCreate(['slug' => 'nepal'], ['name' => 'Nepal', 'deposit_percent' => 20]);

        return Trip::create(['title' => 'Trip '.$slug, 'slug' => $slug, 'destination_id' => $dest->id, 'duration_days' => 14, 'status' => 'published']);
    }

    private function review(string $name, string $source, ?string $date): Review
    {
        return Review::create(['name' => $name, 'source' => $source, 'rating' => 5, 'title' => 'T '.$name, 'body' => 'Body', 'reviewed_at' => $date]);
    }

    private function names(string $slug): array
    {
        return collect($this->getJson("/api/trips/$slug")->assertOk()->json('data.reviews'))->pluck('name')->all();
    }

    public function test_this_trips_reviews_come_first_then_all_the_rest_and_the_newest_is_always_first(): void
    {
        $trip = $this->trip();
        $ownOld = $this->review('own-old', 'tripadvisor', '2024-01-10');
        $ownNew = $this->review('own-new', 'google', '2026-03-01');
        $ownTrust = $this->review('own-trustpilot', 'trustpilot', '2025-06-01');
        $ownDirect = $this->review('own-direct', 'direct', '2026-09-01');   // not one of the three sites: goes with "the rest"
        $trip->reviews()->attach([$ownOld->id, $ownNew->id, $ownTrust->id, $ownDirect->id]);
        $this->review('other-newest', 'tripadvisor', '2026-10-01');
        $this->review('other-old', 'google', '2023-05-05');
        $this->review('other-undated', 'trustpilot', null);

        $this->assertSame(['own-new', 'own-trustpilot', 'own-old', 'other-newest', 'own-direct', 'other-old', 'other-undated'], $this->names('ebc'));

        $flags = collect($this->getJson('/api/trips/ebc')->json('data.reviews'))->pluck('this_trip', 'name');
        $this->assertTrue($flags['own-new']);
        $this->assertFalse($flags['other-newest']);
    }

    public function test_another_trip_shows_its_own_reviews_first(): void
    {
        $a = $this->trip('a');
        $b = $this->trip('b');
        $x = $this->review('only-for-a', 'google', '2022-01-01');
        $y = $this->review('only-for-b', 'google', '2020-01-01');
        $a->reviews()->attach($x->id);
        $b->reviews()->attach($y->id);

        $this->assertSame('only-for-a', $this->names('a')[0]);
        $this->assertSame('only-for-b', $this->names('b')[0]);
    }

    public function test_video_reviews_appear_only_on_the_trips_they_are_attached_to(): void
    {
        $a = $this->trip('a');
        $this->trip('b');
        $v = VideoReview::create(['title' => 'Anna and group', 'youtube_url' => 'https://www.youtube.com/watch?v=abcDEF12345', 'sort' => 1]);
        $a->videoReviews()->attach($v->id);

        $videos = $this->getJson('/api/trips/a')->json('data.video_reviews');
        $this->assertCount(1, $videos);
        $this->assertSame('abcDEF12345', $videos[0]['code']);
        $this->assertSame([], $this->getJson('/api/trips/b')->json('data.video_reviews'));
    }

    public function test_the_what_makes_this_trip_different_blocks_come_from_site_settings(): void
    {
        $this->trip();
        Setting::create(['key' => 'different_title', 'value' => 'Why this trip is different']);
        Setting::create(['key' => 'different_items', 'value' => [['icon' => null, 'title' => 'Our CSI', 'text' => '<p>We give back.</p>']]]);

        $d = $this->getJson('/api/trips/ebc')->json('data.different');
        $this->assertSame('Why this trip is different', $d['title']);
        $this->assertSame('Our CSI', $d['items'][0]['title']);
        $this->assertSame('<p>We give back.</p>', $d['items'][0]['html']);
    }
}
