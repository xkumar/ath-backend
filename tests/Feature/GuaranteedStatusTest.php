<?php

namespace Tests\Feature;

use App\Models\Departure;
use App\Models\Destination;
use App\Models\Trip;
use App\Support\Options;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The departure status "Guaranteed" (the trip page shows it as a filled tick in a green a little stronger than "Available"). */
class GuaranteedStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_guaranteed_is_a_departure_status_and_the_trip_page_gets_it_and_can_still_be_booked(): void
    {
        $this->assertSame('Guaranteed', Options::DEPARTURE_STATUS['guaranteed']);
        $this->assertSame(['available', 'guaranteed', 'selling_fast', 'limited', 'sold_out'], array_keys(Options::DEPARTURE_STATUS));

        $d = Destination::create(['name' => 'Nepal', 'slug' => 'nepal']);
        $t = Trip::create(['title' => 'Trek', 'slug' => 'trek', 'destination_id' => $d->id, 'duration_days' => 5, 'status' => 'published', 'wetravel_ref' => '1', 'booking_deadline_days' => 0]);
        $dep = Departure::create(['trip_id' => $t->id, 'kind' => 'group', 'start_date' => now()->addMonths(2)->toDateString(), 'end_date' => now()->addMonths(2)->addDays(5)->toDateString(), 'capacity' => 12, 'seats_booked' => 0, 'status' => 'guaranteed']);

        $row = collect($this->getJson('/api/trips/trek')->json('data.departures'))->firstWhere('id', $dep->id);
        $this->assertSame('guaranteed', $row['status']);   // listed, not hidden like a sold-out date
        $this->assertTrue($t->departures()->bookable(0)->whereKey($dep->id)->exists());
    }

    public function test_the_two_new_icons_are_in_the_icon_table(): void
    {
        $this->assertDatabaseHas('icons', ['set' => 'status', 'name' => 'guaranteed']);
        $this->assertDatabaseHas('icons', ['set' => 'ui', 'name' => 'zoom']);
    }
}
