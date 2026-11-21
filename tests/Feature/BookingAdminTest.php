<?php

namespace Tests\Feature;

use App\Filament\Resources\Bookings\Pages\ListBookings;
use App\Filament\Resources\Bookings\Pages\ViewBooking;
use App\Filament\Resources\Bookings\RelationManagers\EmailsRelationManager;
use App\Filament\Resources\Bookings\RelationManagers\EventsRelationManager;
use App\Filament\Resources\Bookings\RelationManagers\PaymentsRelationManager;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Resources\Payments\Pages\ViewPayment;
use App\Filament\Resources\Payments\RelationManagers\LogsRelationManager;
use App\Models\Booking;
use App\Models\Departure;
use App\Models\Destination;
use App\Models\Payment;
use App\Models\PriceTier;
use App\Models\Setting;
use App\Models\Trip;
use App\Models\User;
use App\Payments\BookingActions;
use App\Payments\MockGateway;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BookingAdminTest extends TestCase
{
    use RefreshDatabase;

    private Booking $booking;

    private Departure $dep;

    protected function setUp(): void
    {
        parent::setUp();
        config(['payments.gateway' => 'mock', 'mail.default' => 'array']);
        Setting::create(['key' => 'processing_fee_percent', 'value' => 4]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');

        $dest = Destination::create(['name' => 'Nepal', 'slug' => 'nepal', 'deposit_percent' => 20]);
        $trip = Trip::create(['title' => 'Everest Base Camp Trek', 'slug' => 'ebc', 'destination_id' => $dest->id, 'duration_days' => 14, 'booking_provider' => 'hbl', 'status' => 'published']);
        PriceTier::create(['trip_id' => $trip->id, 'min_pax' => 1, 'max_pax' => null, 'price_cents' => 152500]);
        $this->dep = Departure::create(['trip_id' => $trip->id, 'start_date' => now()->addMonths(2)->toDateString(), 'end_date' => now()->addMonths(2)->addDays(13)->toDateString(), 'capacity' => 12, 'status' => 'available']);

        $t = ['name' => 'Anna Keller', 'email' => 'anna@example.com', 'gender' => 'Female', 'date_of_birth' => '1988-04-12', 'phone' => '+41 79 123 45 67', 'nationality' => 'Switzerland', 'passport_number' => 'X1234567'];
        $r = $this->postJson('/api/bookings', ['departure_id' => $this->dep->id, 'pax' => 1, 'travelers' => [$t], 'source' => 'Google search', 'terms' => true])->assertCreated();
        $this->booking = Booking::where('reference', $r->json('booking'))->first();
    }

    private function pay(): void
    {
        $p = $this->booking->payments()->first();
        $this->postJson('/api/payments/callback', ['reference' => $p->reference, 'status' => 'paid', 'amount_cents' => $p->total_cents, 'signature' => MockGateway::sign($p->reference, 'paid', $p->total_cents)])->assertOk();
        $this->booking->refresh();
    }

    public function test_the_booking_and_payment_screens_open_with_their_tabs(): void
    {
        $this->pay();
        $p = $this->booking->payments()->first();
        Livewire::test(ListBookings::class)->assertSuccessful()->assertCanSeeTableRecords([$this->booking]);
        Livewire::test(ViewBooking::class, ['record' => $this->booking->id])->assertSuccessful();
        Livewire::test(ListPayments::class)->assertSuccessful()->assertCanSeeTableRecords([$p]);
        Livewire::test(ViewPayment::class, ['record' => $p->id])->assertSuccessful();
        foreach ([PaymentsRelationManager::class, EmailsRelationManager::class, EventsRelationManager::class] as $rm) {
            Livewire::test($rm, ['ownerRecord' => $this->booking, 'pageClass' => ViewBooking::class])->assertSuccessful();
        }
        Livewire::test(LogsRelationManager::class, ['ownerRecord' => $p, 'pageClass' => ViewPayment::class])->assertSuccessful()->assertCountTableRecords(3);   // we sent, bank replied, bank callback
    }

    public function test_recording_the_balance_confirms_the_booking(): void
    {
        $this->pay();
        $this->assertSame('deposit_paid', $this->booking->status);
        $due = $this->booking->total_cents - $this->booking->paid_cents;

        $p = BookingActions::recordOfflinePayment($this->booking, $due, 'Cash in Kathmandu', null, auth()->id());

        $this->booking->refresh();
        $this->assertSame('balance_paid', $this->booking->status);
        $this->assertSame($this->booking->total_cents, $this->booking->paid_cents);
        $this->assertSame('offline', $p->provider);
        $this->assertSame('balance', $p->kind);
        $this->assertSame(1, $this->dep->fresh()->seats_booked);   // seats were counted once, at the deposit
    }

    public function test_a_payment_above_the_balance_is_refused(): void
    {
        $this->pay();
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        BookingActions::recordOfflinePayment($this->booking, $this->booking->total_cents, 'Cash in Kathmandu');
    }

    public function test_the_record_a_payment_button_works_from_the_booking_page(): void
    {
        $this->pay();
        $before = $this->booking->paid_cents;
        Livewire::test(ViewBooking::class, ['record' => $this->booking->id])
            ->callAction('offline', ['amount' => 500, 'method' => 'Bank transfer', 'note' => 'Wire ref 123'])->assertNotified('Payment recorded');
        $this->assertSame($before + 50000, $this->booking->fresh()->paid_cents);
        $this->assertSame(2, $this->booking->payments()->count());
    }

    public function test_cancelling_releases_the_seats_and_refunded_is_only_a_record(): void
    {
        $this->pay();
        $this->assertSame(1, $this->dep->fresh()->seats_booked);

        Livewire::test(ViewBooking::class, ['record' => $this->booking->id])->callAction('cancel', ['reason' => 'Changed plans']);
        $this->assertSame('cancelled', $this->booking->fresh()->status);
        $this->assertSame(0, $this->dep->fresh()->seats_booked);

        Livewire::test(ViewBooking::class, ['record' => $this->booking->id])->callAction('refunded', ['note' => 'USD 610 via HBL portal']);
        $this->assertSame('refunded', $this->booking->fresh()->status);
        $this->assertSame('refunded', $this->booking->payments()->first()->status);
        $this->assertSame(0, $this->dep->fresh()->seats_booked);      // not released twice
        $this->assertTrue($this->booking->events()->where('event', 'marked_refunded')->exists());
    }

    public function test_ask_the_bank_now_recovers_a_payment_whose_callback_never_came(): void
    {
        $p = $this->booking->payments()->first();
        $p->update(['provider_data' => ['mock_outcome' => 'paid']]);
        Livewire::test(ViewPayment::class, ['record' => $p->id])->callAction('inquire');
        $this->assertSame('captured', $p->fresh()->status);
        $this->assertSame('deposit_paid', $this->booking->fresh()->status);
    }

    public function test_a_payment_flagged_for_review_shows_a_badge_and_can_be_cleared(): void
    {
        $p = $this->booking->payments()->first();
        $this->postJson('/api/payments/callback', ['reference' => $p->reference, 'status' => 'paid', 'amount_cents' => 100, 'signature' => MockGateway::sign($p->reference, 'paid', 100)]);
        $this->assertSame('1', \App\Filament\Resources\Payments\PaymentResource::getNavigationBadge());
        Livewire::test(ViewPayment::class, ['record' => $p->id])->callAction('reviewed');
        $this->assertFalse($p->fresh()->needs_review);
    }
}
