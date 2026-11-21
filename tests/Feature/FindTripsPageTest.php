<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Page;
use App\Models\Trip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FindTripsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_comes_with_its_heading_and_the_shortcuts(): void
    {
        $d = $this->getJson('/api/pages/find-trips')->assertOk()->assertJsonPath('data.template', 'find-trips')->json('data');

        $this->assertSame('Find your trip', $d['content']['heading']);
        $this->assertSame(['Treks in Nepal', 'Short trips', 'Bhutan', 'Group departures'], array_column($d['data']['shortcuts'], 'label'));
        $this->assertSame([], $d['data']['trips']);
    }

    public function test_it_lists_published_trips_with_what_the_filters_need(): void
    {
        $nepal = Destination::create(['name' => 'Nepal', 'slug' => 'nepal']);
        $mk = fn ($slug, $status, $extra = []) => Trip::create(['title' => strtoupper($slug), 'slug' => $slug, 'destination_id' => $nepal->id, 'duration_days' => 12, 'status' => $status, 'wetravel_ref' => '1'] + $extra);
        $trip = $mk('ebc', 'published', ['difficulty_name' => 'Moderate', 'best_months' => [3, 4, 10]]);
        $mk('draft-trip', 'draft');

        $trips = $this->getJson('/api/pages/find-trips')->assertOk()->json('data.data.trips');

        $this->assertCount(1, $trips);
        $this->assertSame($trip->slug, $trips[0]['slug']);
        $this->assertSame('Nepal', $trips[0]['destination']);
        $this->assertSame(12, $trips[0]['days']);
        $this->assertSame('Moderate', $trips[0]['difficulty']['name']);
        $this->assertSame([3, 4, 10], $trips[0]['months']);
        $this->assertSame('both', $trips[0]['type']);
    }

    public function test_the_page_title_is_find_trips(): void
    {
        $this->assertSame('Find trips', Page::where('slug', 'find-trips')->value('title'));
    }
}
