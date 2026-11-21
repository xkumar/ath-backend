<?php

namespace Tests\Feature;

use App\Models\SeasonOffer;
use App\Models\Trip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Filament\Actions\Testing\TestAction as TestAction;
use Tests\TestCase;

class TripOfferTest extends TestCase
{
    use RefreshDatabase;

    private function offer(array $o = []): SeasonOffer
    {
        return SeasonOffer::create($o + ['title' => 'Winter offer', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(5), 'is_active' => true]);
    }

    private function trip(string $slug, int $cents = 100000): Trip
    {
        $dest = \App\Models\Destination::firstOrCreate(['slug' => 'nepal'], ['name' => 'Nepal']);

        return Trip::create(['title' => $slug, 'slug' => $slug, 'destination_id' => $dest->id, 'duration_days' => 10, 'status' => 'published', 'group_pricing' => false, 'price_cents' => $cents, 'booking_provider' => 'hbl']);
    }

    private function departure(Trip $t): \App\Models\Departure
    {
        return \App\Models\Departure::create(['trip_id' => $t->id, 'kind' => 'group', 'start_date' => now()->addMonth(), 'end_date' => now()->addMonth()->addDays(9), 'capacity' => 14, 'status' => 'available']);
    }

    public function test_trip_shows_its_live_offer_only(): void
    {
        $trip = $this->trip('a');
        $this->getJson('/api/trips/a')->assertOk()->assertJsonPath('data.offer', null);

        $offer = $this->offer();
        $trip->update(['season_offer_id' => $offer->id]);
        $this->getJson('/api/trips/a')->assertOk()->assertJsonPath('data.offer.title', 'Winter offer')->assertJsonPath('data.offer.discount', null)->assertJsonPath('data.price.old_from', null);

        $offer->promoCodes()->create(['code' => 'W10', 'type' => 'percent', 'value' => 10, 'scope' => [$trip->id]]);
        $this->getJson('/api/trips/a')->assertJsonPath('data.offer.discount', '10% off');

        $offer->update(['ends_at' => now()->subHour()]);
        $this->getJson('/api/trips/a')->assertJsonPath('data.offer', null)->assertJsonPath('data.price.from', 1000);
    }

    public function test_the_offer_price_comes_from_the_trips_promo_code_everywhere(): void
    {
        $a = $this->trip('a');
        $b = $this->trip('b');
        $offer = $this->offer();
        $a->update(['season_offer_id' => $offer->id]);
        $b->update(['season_offer_id' => $offer->id]);
        // the same code name on two trips, each with its own discount
        $offer->promoCodes()->create(['code' => 'SAVE', 'type' => 'percent', 'value' => 10, 'scope' => [$a->id]]);
        $offer->promoCodes()->create(['code' => 'SAVE', 'type' => 'fixed', 'value' => 200, 'scope' => [$b->id]]);
        $da = $this->departure($a);
        $db = $this->departure($b);

        $this->getJson('/api/trips/a')->assertJsonPath('data.price.from', 900)->assertJsonPath('data.price.old_from', 1000)
            ->assertJsonPath('data.departures.0.price', 900)->assertJsonPath('data.departures.0.old_price', 1000);
        $this->getJson('/api/trips/b')->assertJsonPath('data.price.from', 800)->assertJsonPath('data.price.old_from', 1000);

        // the booking form starts at the full price; the discount comes off only when the code is typed (per traveller)
        $this->assertSame(200000, $this->postJson('/api/bookings/quote', ['departure_id' => $da->id, 'pax' => 2])->json('quote.totalCents'));
        $this->assertSame(180000, $this->postJson('/api/bookings/quote', ['departure_id' => $da->id, 'pax' => 2, 'promo_code' => 'save'])->json('quote.totalCents'));
        $this->assertSame(160000, $this->postJson('/api/bookings/quote', ['departure_id' => $db->id, 'pax' => 2, 'promo_code' => 'SAVE'])->json('quote.totalCents'));   // USD 200 off each of the 2 travellers
        $this->getJson('/api/trips/a')->assertJsonPath('data.offer.code', 'SAVE')->assertJsonPath('data.price.tiers', []);
        // a code of another trip's offer price does not work here
        $other = $this->trip('c');
        $this->postJson('/api/bookings/quote', ['departure_id' => $this->departure($other)->id, 'pax' => 1, 'promo_code' => 'SAVE'])->assertStatus(422);
    }

    public function test_trips_and_promo_codes_are_assigned_from_the_offer_itself(): void
    {
        $this->actingAs(\App\Models\User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');
        $dest = \App\Models\Destination::create(['name' => 'Nepal', 'slug' => 'nepal']);
        $a = Trip::create(['title' => 'A', 'slug' => 'a', 'destination_id' => $dest->id, 'duration_days' => 10]);
        $b = Trip::create(['title' => 'B', 'slug' => 'b', 'destination_id' => $dest->id, 'duration_days' => 10]);

        \Livewire\Livewire::test(\App\Filament\Resources\SeasonOffers\Pages\ManageSeasonOffers::class)
            ->callAction(\Filament\Actions\CreateAction::class, ['title' => 'Winter', 'starts_at' => now()->subDay(), 'ends_at' => now()->addWeek(), 'is_active' => true, 'trips' => [$a->id, $b->id],
                'promoCodes' => [['code' => 'save', 'type' => 'percent', 'value' => 10, 'scope' => [$a->id], 'is_active' => true], ['code' => 'save', 'type' => 'fixed', 'value' => 50, 'scope' => [$b->id], 'is_active' => true]]])
            ->assertHasNoFormErrors();

        $offer = SeasonOffer::where('title', 'Winter')->firstOrFail();
        $this->assertSame($offer->id, $a->fresh()->season_offer_id);
        $this->assertSame($offer->id, $b->fresh()->season_offer_id);
        $this->assertSame(2, $offer->promoCodes()->where('code', 'SAVE')->count());

        // taking a trip off the offer clears it on the trip
        \Livewire\Livewire::test(\App\Filament\Resources\SeasonOffers\Pages\ManageSeasonOffers::class)
            ->callAction(TestAction::make('edit')->table($offer), ['trips' => [$a->id], 'promoCodes' => []])->assertHasNoFormErrors();
        $this->assertSame($offer->id, $a->fresh()->season_offer_id);
        $this->assertNull($b->fresh()->season_offer_id);
    }
}
