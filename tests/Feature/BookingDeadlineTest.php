<?php

namespace Tests\Feature;

use App\Models\Departure;
use App\Models\Trip;
use App\Support\Dates;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\TestDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingDeadlineTest extends TestCase
{
    use RefreshDatabase;

    public function test_departures_inside_the_deadline_are_hidden_from_the_trip_page(): void
    {
        $this->seed([ReferenceDataSeeder::class, TestDataSeeder::class]);
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        $trip->departures()->forceDelete();
        $this->assertSame(3, (int) $trip->fresh()->booking_deadline_days);   // the default for every trip

        foreach ([1, 2, 3, 4, 20] as $in) {
            $start = Dates::now()->addDays($in);
            Departure::create(['trip_id' => $trip->id, 'kind' => 'group', 'start_date' => $start->toDateString(), 'end_date' => $start->copy()->addDays(8)->toDateString(), 'capacity' => 14, 'seats_booked' => 0, 'status' => 'open']);
        }
        $days = fn () => collect($this->getJson('/api/trips/langtang-valley-trek')->assertOk()->json('data.departures'))
            ->map(fn ($d) => Dates::now()->startOfDay()->diffInDays(\Illuminate\Support\Carbon::parse($d['start'], Dates::timezone())->startOfDay()))->map(fn ($n) => (int) $n)->values()->all();

        $this->assertSame([3, 4, 20], $days());
        $trip->update(['booking_deadline_days' => 10]);
        $this->assertSame([20], $days());
        $trip->update(['booking_deadline_days' => 0]);
        $this->assertSame([1, 2, 3, 4, 20], $days());
    }
}
