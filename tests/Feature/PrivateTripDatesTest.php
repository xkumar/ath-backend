<?php

namespace Tests\Feature;

use App\Filament\Resources\Trips\Pages\EditTrip;
use App\Models\Booking;
use App\Models\Destination;
use App\Models\Trip;
use App\Models\User;
use App\Support\Dates;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Departures > Private trip > "Show dates": the chosen dates reach the trip page and are booked with our own (HBL) form. */
class PrivateTripDatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_dates_are_saved_shown_and_can_be_booked_online(): void
    {
        config(['payments.gateway' => 'mock', 'mail.default' => 'array']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $nepal = Destination::firstOrCreate(['slug' => 'nepal'], ['name' => 'Nepal', 'is_active' => true, 'deposit_percent' => 20]);
        // a trip whose group departures are booked through WeTravel
        $trip = Trip::create(['title' => 'Private Trek', 'slug' => 'private-trek', 'status' => 'published', 'destination_id' => $nepal->id, 'duration_days' => 5, 'booking_provider' => 'wetravel', 'wetravel_ref' => '1', 'price_cents' => 100000, 'group_pricing' => false]);
        $date = Dates::now()->addMonths(3)->toDateString();

        Livewire::test(EditTrip::class, ['record' => $trip->id])
            ->fillForm(['private_show_dates' => true])->set('data.private_dates', [$date])->call('save')->assertHasNoFormErrors();

        $dep = $trip->departures()->where('kind', 'private')->sole();
        $this->assertSame($date, $dep->start_date->toDateString());
        $this->assertSame(0, $trip->departures()->where('kind', 'group')->count());

        $api = $this->getJson('/api/trips/private-trek')->assertOk()->json('data');
        $this->assertSame([$dep->id], array_column($api['private_departures'], 'id'));
        $this->assertSame([], $api['departures']);

        $traveler = ['name' => 'Anna Keller', 'email' => 'anna@example.com', 'gender' => 'Female', 'date_of_birth' => '1988-04-12', 'phone' => '+41 79 123 45 67', 'nationality' => 'Switzerland', 'passport_number' => 'X1234567'];
        $order = ['departure_id' => $dep->id, 'pax' => 1, 'travelers' => [$traveler], 'source' => 'Google search', 'terms' => true];
        $r = $this->postJson('/api/bookings', $order)->assertCreated();
        $booking = Booking::where('reference', $r->json('booking'))->first();
        $this->assertSame(['hbl', 100000, true], [$booking->provider, $booking->total_cents, $booking->snapshot['private']]);
        $this->assertSame('Private Trek private trip deposit', $booking->payments()->first()->purpose);

        // "Show dates" switched off: nothing is offered or bookable, and the chosen date is kept
        Livewire::test(EditTrip::class, ['record' => $trip->id])->fillForm(['private_show_dates' => false])->call('save')->assertHasNoFormErrors();
        $this->assertSame([], $this->getJson('/api/trips/private-trek')->json('data.private_departures'));
        $this->postJson('/api/bookings', $order)->assertStatus(422)->assertJsonValidationErrors('departure_id');
        $this->assertSame(1, $trip->departures()->where('kind', 'private')->count());
    }

    public function test_private_dates_can_have_their_own_price_or_prices_by_group_size(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $nepal = Destination::firstOrCreate(['slug' => 'nepal'], ['name' => 'Nepal', 'is_active' => true, 'deposit_percent' => 20]);
        $trip = Trip::create(['title' => 'Priced Trek', 'slug' => 'priced-trek', 'status' => 'published', 'destination_id' => $nepal->id, 'duration_days' => 5, 'booking_provider' => 'hbl', 'price_cents' => 100000, 'group_pricing' => false, 'private_show_dates' => true]);
        $date = Dates::now()->addMonths(3)->toDateString();
        $dep = \App\Models\Departure::create(['trip_id' => $trip->id, 'start_date' => $date, 'end_date' => $date, 'capacity' => 0, 'status' => 'available', 'kind' => 'private']);
        $group = \App\Models\Departure::create(['trip_id' => $trip->id, 'start_date' => $date, 'end_date' => $date, 'capacity' => 0, 'status' => 'available', 'kind' => 'group']);
        $unit = fn (int $pax, int $id) => $this->postJson('/api/bookings/quote', ['departure_id' => $id, 'pax' => $pax])->assertOk()->json('quote.unitCents');
        $save = fn (array $data) => Livewire::test(EditTrip::class, ['record' => $trip->id])->fillForm($data)->call('save')->assertHasNoFormErrors();

        $this->assertSame(100000, $unit(2, $dep->id));   // nothing set: the trip's normal price
        $this->assertNull($this->getJson('/api/trips/priced-trek')->json('data.private_price'));

        $save(['private_price_cents' => 1500]);
        $this->assertSame(150000, $unit(2, $dep->id));
        $this->assertSame(100000, $unit(2, $group->id));   // group departures keep their price
        $this->assertSame(1500, $this->getJson('/api/trips/priced-trek')->json('data.private_price.from'));

        $save(['private_group_pricing' => true, 'private_price_tiers' => [
            ['min_pax' => 1, 'max_pax' => 1, 'label' => null, 'price_cents' => 2000, 'is_display' => false],
            ['min_pax' => 2, 'max_pax' => null, 'label' => null, 'price_cents' => 1200, 'is_display' => true],
        ]]);
        $this->assertSame([200000, 120000, 120000], [$unit(1, $dep->id), $unit(2, $dep->id), $unit(6, $dep->id)]);
        $api = $this->getJson('/api/trips/priced-trek')->json('data.private_price');
        $this->assertSame([true, 1200, 2], [$api['group'], $api['from'], count($api['tiers'])]);
        // it loads back in dollars, ready to edit
        Livewire::test(EditTrip::class, ['record' => $trip->id])->assertFormSet(fn ($state) => collect($state['private_price_tiers'])->pluck('price_cents')->map(fn ($v) => (int) $v)->values()->all() === [2000, 1200]);
    }

    public function test_private_dates_have_their_own_minimum_participants_and_booking_deadline(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $nepal = Destination::firstOrCreate(['slug' => 'nepal'], ['name' => 'Nepal', 'is_active' => true, 'deposit_percent' => 20]);
        $trip = Trip::create(['title' => 'Limit Trek', 'slug' => 'limit-trek', 'status' => 'published', 'destination_id' => $nepal->id, 'duration_days' => 5, 'booking_provider' => 'hbl', 'price_cents' => 100000, 'group_pricing' => false, 'private_show_dates' => true]);
        $mk = fn (string $kind) => \App\Models\Departure::create(['trip_id' => $trip->id, 'start_date' => Dates::now()->addDays(10)->toDateString(), 'end_date' => Dates::now()->addDays(14)->toDateString(), 'capacity' => 0, 'status' => 'available', 'kind' => $kind]);
        [$private, $group] = [$mk('private'), $mk('group')];
        $quote = fn (int $pax, int $id) => $this->postJson('/api/bookings/quote', ['departure_id' => $id, 'pax' => $pax]);

        Livewire::test(EditTrip::class, ['record' => $trip->id])->fillForm(['private_min_pax' => 3, 'private_booking_deadline_days' => 5])->call('save')->assertHasNoFormErrors();
        $quote(2, $private->id)->assertStatus(422)->assertJsonValidationErrors('pax');
        $quote(3, $private->id)->assertOk();
        $quote(1, $group->id)->assertOk();   // group departures keep their own minimum
        $d = $this->getJson('/api/trips/limit-trek')->json('data');
        $this->assertSame([3, 1, 1], [$d['booking']['private_min_participants'], $d['booking']['min_participants'], count($d['private_departures'])]);

        // closer than the deadline: no longer offered
        $trip->update(['private_booking_deadline_days' => 20]);
        $this->assertSame([], $this->getJson('/api/trips/limit-trek')->json('data.private_departures'));
    }
}
