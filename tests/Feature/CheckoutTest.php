<?php

namespace Tests\Feature;

use App\Models\Addon;
use App\Models\Booking;
use App\Models\Departure;
use App\Models\Destination;
use App\Models\EmailLog;
use App\Models\Payment;
use App\Models\PriceTier;
use App\Models\PromoCode;
use App\Models\Setting;
use App\Models\Trip;
use App\Payments\MockGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    private Departure $dep;

    protected function setUp(): void
    {
        parent::setUp();
        config(['payments.gateway' => 'mock', 'mail.default' => 'array']);
        Setting::create(['key' => 'processing_fee_percent', 'value' => 4]);
        Setting::create(['key' => 'staff_notification_email', 'value' => 'staff@example.com']);
        $dest = Destination::create(['name' => 'Nepal', 'slug' => 'nepal', 'deposit_percent' => 20]);
        $trip = Trip::create(['title' => 'Everest Base Camp Trek', 'slug' => 'ebc', 'destination_id' => $dest->id, 'duration_days' => 14, 'booking_provider' => 'hbl', 'status' => 'published']);
        foreach ([[1, 1, 159500], [2, 6, 152500], [7, null, 149000]] as [$min, $max, $c]) {
            PriceTier::create(['trip_id' => $trip->id, 'min_pax' => $min, 'max_pax' => $max, 'price_cents' => $c]);
        }
        $this->dep = Departure::create(['trip_id' => $trip->id, 'start_date' => now()->addMonths(2)->toDateString(), 'end_date' => now()->addMonths(2)->addDays(13)->toDateString(), 'capacity' => 12, 'status' => 'available']);
    }

    private function traveler(string $name = 'Anna Keller', string $email = 'anna@example.com'): array
    {
        return ['name' => $name, 'email' => $email, 'gender' => 'Female', 'date_of_birth' => '1988-04-12', 'phone' => '+41 79 123 45 67', 'nationality' => 'Switzerland', 'passport_number' => 'X1234567'];
    }

    private function payload(array $over = []): array
    {
        return $over + ['departure_id' => $this->dep->id, 'pax' => 2, 'travelers' => [$this->traveler(), $this->traveler('Min-jun Park', 'minjun@example.com')], 'source' => 'Google search', 'notes' => 'Vegetarian', 'terms' => true];
    }

    private function bankCallback(Payment $p, string $status, ?int $amount = null, ?string $sig = null)
    {
        $amount ??= $p->total_cents;

        return $this->postJson('/api/payments/callback', ['reference' => $p->reference, 'status' => $status, 'amount_cents' => $amount, 'signature' => $sig ?? MockGateway::sign($p->reference, $status, $amount)]);
    }

    public function test_quote_uses_the_group_size_tier_and_adds_the_fee(): void
    {
        $q = $this->postJson('/api/bookings/quote', ['departure_id' => $this->dep->id, 'pax' => 2])->assertOk()->json('quote');
        $this->assertSame(152500, $q['unitCents']);
        $this->assertSame(305000, $q['totalCents']);
        $this->assertSame(61000, $q['depositCents']);     // 20%
        $this->assertSame(2440, $q['feeCents']);          // 4% of the deposit
        $this->assertSame(63440, $q['payNowCents']);
    }

    public function test_a_trip_with_a_minimum_number_of_participants_refuses_smaller_bookings(): void
    {
        $this->assertSame(1, $this->dep->trip->fresh()->minParticipants());   // every trip starts at 1
        $this->getJson('/api/trips/ebc')->assertOk()->assertJsonPath('data.booking.min_participants', 1);
        $this->dep->trip->update(['min_participants' => 2]);
        $this->getJson('/api/trips/ebc')->assertOk()->assertJsonPath('data.booking.min_participants', 2);
        $this->postJson('/api/bookings/quote', ['departure_id' => $this->dep->id, 'pax' => 1])->assertStatus(422)->assertJsonValidationErrors('pax');
        $this->postJson('/api/bookings', $this->payload(['pax' => 1, 'travelers' => [$this->traveler()]]))->assertStatus(422)->assertJsonValidationErrors('pax');
        $this->assertSame(0, Booking::count());
        $this->postJson('/api/bookings', $this->payload())->assertCreated();
    }

    public function test_quote_includes_addons_and_a_promo_code(): void
    {
        $a = Addon::create(['name' => 'Extra night', 'price_cents' => 8000, 'pricing_unit' => 'per_person', 'is_active' => true]);
        $this->dep->trip->addons()->attach($a->id);
        PromoCode::create(['code' => 'ACE5', 'type' => 'percent', 'value' => 5, 'is_active' => true]);
        $q = $this->postJson('/api/bookings/quote', ['departure_id' => $this->dep->id, 'pax' => 2, 'addons' => [['id' => $a->id, 'qty' => 1]], 'promo_code' => 'ace5'])->assertOk()->json('quote');
        $this->assertSame(8000, $q['addonCents']);   // 1 chosen, not multiplied by the 2 travelers
        $this->assertSame(15250, $q['discountCents']);    // 5% of the trip price only
        $this->assertSame(305000 + 8000 - 15250, $q['totalCents']);
        $this->postJson('/api/bookings/quote', ['departure_id' => $this->dep->id, 'pax' => 2, 'promo_code' => 'NOPE'])->assertStatus(422)->assertJsonValidationErrors('promo_code');
    }

    public function test_checkout_creates_a_pending_booking_and_returns_the_bank_page(): void
    {
        $r = $this->postJson('/api/bookings', $this->payload())->assertCreated();
        $this->assertStringContainsString('/mock-pay/', $r->json('pay_url'));
        $b = Booking::where('reference', $r->json('booking'))->first();
        $this->assertSame('pending', $b->status);
        $this->assertSame(2, $b->travelers()->count());
        $this->assertSame('X1234567', $b->travelers()->where('is_lead', true)->first()->passport_number);
        $p = $b->payments()->first();
        $this->assertSame('initiated', $p->status);
        $this->assertSame(63440, $p->total_cents);
        $this->assertSame(2, $p->logs()->count());        // request and response
        $this->assertSame(0, $this->dep->fresh()->seats_booked);
    }

    public function test_checkout_rejects_missing_details_and_unaccepted_terms(): void
    {
        $bad = $this->payload(['terms' => false]);
        unset($bad['travelers'][1]['passport_number']);
        $this->postJson('/api/bookings', $bad)->assertStatus(422)->assertJsonValidationErrors(['terms', 'travelers.1.passport_number']);
        $this->assertSame(0, Booking::count());
    }

    public function test_only_the_signed_bank_callback_marks_a_payment_paid(): void
    {
        $this->postJson('/api/bookings', $this->payload());
        $p = Payment::first();

        $this->bankCallback($p, 'paid', null, 'forged')->assertStatus(400);
        $this->assertSame('initiated', $p->fresh()->status);

        $this->bankCallback($p, 'paid')->assertOk();
        $p->refresh();
        $b = $p->booking->fresh();
        $this->assertSame('captured', $p->status);
        $this->assertSame('deposit_paid', $b->status);
        $this->assertSame(61000, $b->paid_cents);
        $this->assertSame(2, $this->dep->fresh()->seats_booked);
        $this->assertNotNull($p->callback_at);
    }

    public function test_a_callback_that_arrives_twice_changes_nothing_the_second_time(): void
    {
        $this->postJson('/api/bookings', $this->payload());
        $p = Payment::first();
        $this->bankCallback($p, 'paid')->assertOk();
        $this->bankCallback($p, 'paid')->assertOk();
        $this->bankCallback($p, 'failed')->assertOk();       // a late "failed" never undoes a paid payment

        $this->assertSame('captured', $p->fresh()->status);
        $this->assertSame(61000, $p->booking->fresh()->paid_cents);
        $this->assertSame(2, $this->dep->fresh()->seats_booked);
        $this->assertSame(1, EmailLog::where('kind', 'booking_paid')->count());
        $this->assertSame(1, EmailLog::where('kind', 'staff_booking_paid')->count());
    }

    public function test_paid_emails_go_to_the_customer_and_to_staff_and_are_logged(): void
    {
        $this->postJson('/api/bookings', $this->payload());
        $p = Payment::first();
        $this->bankCallback($p, 'paid');

        $customer = EmailLog::where('kind', 'booking_paid')->first();
        $this->assertSame('anna@example.com', $customer->to_email);
        $this->assertStringNotContainsString($p->booking->reference, $customer->body_html);   // the sales team sends the reference later
        $this->assertStringNotContainsString($p->booking->reference, $customer->subject);
        $this->assertStringContainsString('USD 634.40', $customer->body_html);
        $this->assertSame('sent', $customer->status);
        $staff = EmailLog::where('kind', 'staff_booking_paid')->first();
        $this->assertSame('staff@example.com', $staff->to_email);
        $this->assertStringContainsString($p->booking->reference, $staff->body_html);   // the team does see it
    }

    public function test_a_declined_payment_leaves_the_booking_pending_and_tells_the_customer(): void
    {
        $this->postJson('/api/bookings', $this->payload());
        $p = Payment::first();
        $this->bankCallback($p, 'failed')->assertOk();

        $this->assertSame('failed', $p->fresh()->status);
        $this->assertSame('pending', $p->booking->fresh()->status);
        $this->assertSame(0, $this->dep->fresh()->seats_booked);
        $this->assertSame(1, EmailLog::where('kind', 'payment_failed')->count());
        $this->getJson('/api/payments/'.$p->reference)->assertOk()->assertJsonPath('payment', 'failed');
    }

    public function test_a_wrong_amount_from_the_bank_is_flagged_for_review(): void
    {
        $this->postJson('/api/bookings', $this->payload());
        $p = Payment::first();
        $this->bankCallback($p, 'paid', 100)->assertOk();
        $this->assertTrue($p->fresh()->needs_review);
    }

    public function test_a_lost_callback_is_recovered_by_asking_the_bank(): void
    {
        $this->postJson('/api/bookings', $this->payload());
        $p = Payment::first();
        $p->update(['provider_data' => ['mock_outcome' => 'paid'], 'created_at' => now()->subMinutes(30)]);

        $this->artisan('payments:inquire')->assertSuccessful();
        $this->assertSame('captured', $p->fresh()->status);
        $this->assertSame('deposit_paid', $p->booking->fresh()->status);
        $this->assertNull($p->fresh()->callback_at);
    }

    public function test_the_mock_bank_page_runs_the_whole_flow(): void
    {
        $this->postJson('/api/bookings', $this->payload());
        $p = Payment::first();
        $this->get('/mock-pay/'.$p->reference)->assertOk()->assertSee('USD 634.40');
        $this->post('/mock-pay/'.$p->reference, ['outcome' => 'paid'])->assertRedirectContains('/booking/result/?ref='.$p->reference);
        $this->assertSame('captured', $p->fresh()->status);
    }

    public function test_a_full_or_past_departure_and_a_wetravel_trip_cannot_be_booked(): void
    {
        $this->dep->update(['status' => 'sold_out']);
        $this->postJson('/api/bookings', $this->payload())->assertStatus(422)->assertJsonValidationErrors('departure_id');
        $this->dep->update(['status' => 'available']);
        $this->dep->trip->update(['booking_provider' => 'wetravel']);
        $this->postJson('/api/bookings', $this->payload())->assertStatus(422)->assertJsonValidationErrors('departure_id');
    }

    public function test_with_group_price_off_every_group_size_pays_the_one_trip_price(): void
    {
        $this->dep->trip->update(['group_pricing' => false, 'price_cents' => 140000]);
        foreach ([1, 3, 8] as $pax) {
            $q = $this->postJson('/api/bookings/quote', ['departure_id' => $this->dep->id, 'pax' => $pax])->assertOk()->json('quote');
            $this->assertSame(140000, $q['unitCents']);
            $this->assertSame(140000 * $pax, $q['totalCents']);
        }
    }

    public function test_with_group_price_off_and_no_trip_price_a_booking_cannot_be_priced(): void
    {
        $this->dep->trip->update(['group_pricing' => false, 'price_cents' => null]);
        $this->postJson('/api/bookings/quote', ['departure_id' => $this->dep->id, 'pax' => 2])->assertStatus(422);
    }

    public function test_the_trip_api_shows_the_trip_price_and_hides_the_group_list_when_group_price_is_off(): void
    {
        $on = $this->getJson('/api/trips/ebc')->assertOk()->json('data.price');
        $this->assertTrue($on['group_pricing']);
        $this->assertCount(3, $on['tiers']);
        $this->assertSame(1525, $on['from']);              // the tier for 2 travelers

        $this->dep->trip->update(['group_pricing' => false, 'price_cents' => 140000, 'group_departures' => true]);
        $off = $this->getJson('/api/trips/ebc')->assertOk()->json('data');
        $this->assertFalse($off['price']['group_pricing']);
        $this->assertSame([], $off['price']['tiers']);
        $this->assertSame(1400, $off['price']['from']);
        $this->assertSame(1400, $off['departures'][0]['price']);
        $this->assertSame(1400, collect($this->getJson('/api/trips')->json('data') ?? $this->getJson('/api/trips')->json())->firstWhere('slug', 'ebc')['from_price']);
    }

    public function test_only_the_add_ons_chosen_for_the_trip_are_offered_and_bookable(): void
    {
        $chosen = Addon::create(['name' => 'Extra night', 'price_cents' => 6000, 'pricing_unit' => 'per_person', 'is_active' => true]);
        $other = Addon::create(['name' => 'Heli return', 'price_cents' => 65000, 'pricing_unit' => 'per_person', 'is_active' => true]);
        $off = Addon::create(['name' => 'Switched off', 'price_cents' => 1000, 'pricing_unit' => 'per_booking', 'is_active' => false]);
        $this->dep->trip->addons()->attach([$chosen->id, $off->id]);

        $shown = $this->getJson('/api/trips/ebc')->assertOk()->json('data.booking.addons');
        $this->assertSame(['Extra night'], collect($shown)->pluck('name')->all());   // not the unchosen one, not the inactive one

        $q = fn (int $id) => $this->postJson('/api/bookings/quote', ['departure_id' => $this->dep->id, 'pax' => 2, 'addons' => [['id' => $id, 'qty' => 1]]]);
        $q($chosen->id)->assertOk()->assertJsonPath('quote.addonCents', 6000);
        $q($other->id)->assertStatus(422)->assertJsonValidationErrors('addons');
        $q($off->id)->assertStatus(422)->assertJsonValidationErrors('addons');
    }

    public function test_custom_add_ons_come_first_are_bookable_and_belong_to_their_trip_only(): void
    {
        $shared = Addon::create(['name' => 'Extra night', 'price_cents' => 6000, 'pricing_unit' => 'per_person', 'is_active' => true]);
        $this->dep->trip->addons()->attach($shared->id);
        $mine = $this->dep->trip->customAddons()->create(['name' => 'Sherpa porter', 'price_cents' => 24000, 'pricing_unit' => 'per_booking', 'is_active' => true, 'max_qty' => 2, 'sort' => 5]);
        $this->dep->trip->customAddons()->create(['name' => 'Switched off', 'price_cents' => 1000, 'pricing_unit' => 'per_booking', 'is_active' => false]);
        $elsewhere = Trip::create(['title' => 'Other', 'slug' => 'other', 'destination_id' => $this->dep->trip->destination_id, 'duration_days' => 3])
            ->customAddons()->create(['name' => 'Other trip porter', 'price_cents' => 5000, 'pricing_unit' => 'per_booking', 'is_active' => true]);

        // the trip's own add-ons are listed before the shared ones; an inactive one is not listed
        $shown = $this->getJson('/api/trips/ebc')->assertOk()->json('data.booking.addons');
        $this->assertSame(['Sherpa porter', 'Extra night'], collect($shown)->pluck('name')->all());

        $q = fn (int $id, int $qty = 1) => $this->postJson('/api/bookings/quote', ['departure_id' => $this->dep->id, 'pax' => 2, 'addons' => [['id' => $id, 'qty' => $qty]]]);
        $q($mine->id)->assertOk()->assertJsonPath('quote.addonCents', 24000);
        $q($mine->id, 3)->assertStatus(422)->assertJsonValidationErrors('addons');   // over its maximum
        $q($elsewhere->id)->assertStatus(422)->assertJsonValidationErrors('addons');   // another trip's own add-on

        // the Add-ons section lists the shared ones only
        $this->assertSame(['Extra night'], Addon::shared()->pluck('name')->all());
    }

    public function test_a_departure_without_a_seat_limit_takes_any_group_up_to_14_and_one_with_a_limit_refuses_more(): void
    {
        $dep = \App\Models\Departure::firstOrFail();
        $dep->update(['capacity' => 0, 'seats_booked' => 30, 'status' => 'available']);   // no limit: the seats booked do not matter
        $this->assertNull($dep->fresh()->seatsLeft());
        $this->postJson('/api/bookings', $this->payload())->assertSuccessful();   // 2 travelers

        $dep->update(['capacity' => 2, 'seats_booked' => 1]);   // a limit of 2 with 1 taken: one seat left
        $this->assertSame(1, $dep->fresh()->seatsLeft());
        $this->postJson('/api/bookings', $this->payload())->assertStatus(422)->assertJsonValidationErrors('departure_id');   // 2 travelers, 1 seat left

        $this->assertNull(\App\Models\Departure::make(['capacity' => 0])->seatsLeft());
        $this->assertSame(0, \App\Models\Departure::make(['capacity' => 3, 'seats_booked' => 5])->seatsLeft());
    }
}
