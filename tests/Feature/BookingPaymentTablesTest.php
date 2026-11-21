<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingTraveler;
use App\Models\Payment;
use App\Models\PaymentLog;
use App\Models\Trip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BookingPaymentTablesTest extends TestCase
{
    use RefreshDatabase;

    private function booking(): Booking
    {
        $trip = Trip::create(['title' => 'Test Trek', 'slug' => 'test-trek-'.uniqid(), 'duration_days' => 14, 'destination_id' => \App\Models\Destination::create(['name' => 'Nepal', 'slug' => 'nepal-'.uniqid()])->id]);

        return Booking::create([
            'reference' => 'ATH-'.strtoupper(substr(uniqid(), -6)), 'trip_id' => $trip->id, 'provider' => 'hbl', 'pax' => 2,
            'lead_name' => 'Anna Keller', 'lead_email' => 'anna@example.com', 'total_cents' => 305000, 'deposit_cents' => 61000,
            'snapshot' => ['trip' => 'Test Trek'], 'terms_accepted_at' => now(), 'terms_accepted_ip' => '203.0.113.9',
        ]);
    }

    public function test_seat_holds_are_gone(): void
    {
        $this->assertFalse(Schema::hasTable('seat_holds'));
    }

    public function test_passport_and_birth_date_are_encrypted_at_rest(): void
    {
        $b = $this->booking();
        $t = $b->travelers()->create(['name' => 'Anna Keller', 'is_lead' => true, 'gender' => 'Female', 'date_of_birth' => '1988-04-12',
            'phone' => '+41 79 123 45 67', 'nationality' => 'Switzerland', 'passport_number' => 'X1234567']);

        $raw = DB::table('booking_travelers')->where('id', $t->id)->first();
        $this->assertStringNotContainsString('X1234567', $raw->passport_number);
        $this->assertStringNotContainsString('1988', $raw->date_of_birth);

        $fresh = BookingTraveler::find($t->id);
        $this->assertSame('X1234567', $fresh->passport_number);
        $this->assertSame('1988-04-12', $fresh->date_of_birth);
        $this->assertTrue($b->fresh()->terms_accepted_at->isToday());
    }

    public function test_a_payment_can_be_followed_from_start_to_bank_confirmation(): void
    {
        $b = $this->booking();
        $p = $b->payments()->create(['reference' => 'PAY-'.uniqid(), 'kind' => 'deposit', 'amount_cents' => 61000, 'fee_cents' => 2440,
            'total_cents' => 63440, 'provider' => 'hbl', 'payment_url' => 'https://pay.example/ui/abc']);

        $this->assertSame('USD', $p->fresh()->currency);
        $this->assertSame('initiated', $p->fresh()->status);

        $p->logs()->create(['direction' => 'callback', 'http_status' => 200, 'payload' => ['respCode' => '0000']]);
        $p->update(['status' => 'captured', 'paid_at' => now(), 'callback_at' => now(), 'provider_ref' => 'INV123']);

        $this->assertSame(1, PaymentLog::where('payment_id', $p->id)->count());
        $this->assertSame('captured', Payment::find($p->id)->status);
        $this->assertNotNull(Payment::find($p->id)->callback_at);
    }
}
