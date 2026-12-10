<?php

namespace Tests\Feature;

use App\Support\Meals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MealsTest extends TestCase
{
    use RefreshDatabase;

    public function test_meals_read_as_one_sentence(): void
    {
        $this->assertSame('Breakfast, lunch and dinner included', Meals::format(['breakfast', 'lunch', 'dinner']));
        $this->assertSame('Breakfast, lunch, dinner and farewell dinner included', Meals::format(['breakfast', 'lunch', 'dinner', 'farewell_dinner']));
        $this->assertSame('Lunch included', Meals::format(['lunch']));
        $this->assertNull(Meals::format([]));
    }

    public function test_old_text_becomes_choices(): void
    {
        $this->assertSame(['breakfast', 'lunch', 'dinner'], Meals::parse('Included'));
        $this->assertSame(['breakfast', 'lunch'], Meals::parse('Breakfast and lunch'));
        $this->assertSame(['dinner', 'farewell_dinner'], Meals::parse('Farewell dinner'));
        $this->assertSame([], Meals::parse('Not included'));
    }

    public function test_itinerary_day_meals_are_ticked_and_the_api_shows_the_sentence(): void
    {
        $trip = \App\Models\Trip::create(['title' => 'Meal Trek', 'slug' => 'meal-trek', 'destination_id' => \App\Models\Destination::create(['name' => 'Nepal', 'slug' => 'nepal'])->id, 'duration_days' => 5, 'status' => 'published']);
        $trip->itineraryDays()->create(['day_no' => 1, 'title' => 'Arrive', 'meal_options' => ['breakfast', 'dinner']]);
        $trip->itineraryDays()->create(['day_no' => 2, 'title' => 'Walk', 'meal_options' => null]);

        $days = $this->getJson('/api/trips/meal-trek')->json('data.itinerary');
        $this->assertSame('Breakfast and dinner included', $days[0]['stats']['meals'] ?? $days[0]['meals'] ?? null);
        $this->assertSame('No meals included', $days[1]['stats']['meals'] ?? $days[1]['meals'] ?? null);
    }

    public function test_distance_table_is_generated_from_the_itinerary_and_shows_only_when_switched_on(): void
    {
        $trip = \App\Models\Trip::create(['title' => 'Dist Trek', 'slug' => 'dist-trek', 'destination_id' => \App\Models\Destination::create(['name' => 'Nepal', 'slug' => 'nepal'])->id, 'duration_days' => 3, 'status' => 'published']);
        $trip->itineraryDays()->create(['day_no' => 1, 'title' => 'Fly to Lukla', 'accommodation' => 'Guesthouse in Phakding', 'distance_km' => 8, 'activities' => [['type' => 'drive', 'duration' => '2 hrs'], ['type' => 'trek', 'duration' => '3-4 hrs']], 'altitudes' => [['place' => 'Phakding', 'altitude_m' => 2610], ['place' => 'Lukla', 'altitude_m' => 2840]]]);
        $trip->itineraryDays()->create(['day_no' => 2, 'title' => 'Trek to Namche', 'accommodation' => 'Lodge in Namche Bazaar', 'distance_km' => 11.5]);

        $gen = \App\Support\DistanceTable::fromItinerary($trip);
        $this->assertSame(['Day 1', 'Phakding', 'Phakding', 8.0, '3-4 hrs', 2840], [$gen[0]['day'], $gen[0]['start'], $gen[0]['end'], $gen[0]['distance_km'], $gen[0]['duration'], $gen[0]['altitude_m']]);
        $this->assertSame(['Phakding', 'Namche Bazaar'], [$gen[1]['start'], $gen[1]['end']]);   // a day starts where the night before ended

        $this->getJson('/api/trips/dist-trek')->assertJsonPath('data.map.distance', null);
        $trip->update(['show_distance' => true]);
        $d = $this->getJson('/api/trips/dist-trek')->json('data.map.distance');
        $this->assertSame('19.5', $d['total']['km']);
        // rows edited and saved in the editor win over the generated ones
        $trip->update(['distance_table' => [['day' => 'Day 1', 'start' => 'A', 'end' => 'B', 'distance_km' => 3, 'duration' => '1 hr', 'altitude_m' => 100]]]);
        $this->assertSame('B', $this->getJson('/api/trips/dist-trek')->json('data.map.distance.rows.0.end'));
    }
}
