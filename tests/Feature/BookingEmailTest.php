<?php

namespace Tests\Feature;

use App\Filament\Resources\EmailTemplates\Pages\EditEmailTemplate;
use App\Filament\Resources\EmailTemplates\Pages\ListEmailTemplates;
use App\Models\Addon;
use App\Models\Departure;
use App\Models\Destination;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\Payment;
use App\Models\PriceTier;
use App\Models\Setting;
use App\Models\Trip;
use App\Models\User;
use App\Payments\BookingMerge;
use App\Payments\MockGateway;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BookingEmailTest extends TestCase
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
        PriceTier::create(['trip_id' => $trip->id, 'min_pax' => 1, 'max_pax' => null, 'price_cents' => 152500]);
        $this->dep = Departure::create(['trip_id' => $trip->id, 'start_date' => now()->addMonths(2)->toDateString(), 'end_date' => now()->addMonths(2)->addDays(13)->toDateString(), 'capacity' => 12, 'status' => 'available']);
    }

    private function book(): Payment
    {
        $a = Addon::create(['name' => 'Extra night in Kathmandu', 'price_cents' => 6000, 'pricing_unit' => 'per_person', 'is_active' => true]);
        $this->dep->trip->addons()->attach($a->id);
        $t = fn ($n, $e, $pp) => ['name' => $n, 'email' => $e, 'gender' => 'Female', 'date_of_birth' => '1988-04-12', 'phone' => '+41 79 123 45 67', 'nationality' => 'Switzerland', 'passport_number' => $pp];
        $this->postJson('/api/bookings', [
            'departure_id' => $this->dep->id, 'pax' => 2, 'addons' => [['id' => $a->id, 'qty' => 1]], 'source' => 'Google search', 'notes' => 'Vegetarian meals please', 'terms' => true,
            'travelers' => [$t('Anna Keller', 'anna@example.com', 'X1234567'), $t('Min-jun Park', 'minjun@example.com', 'M98765432')],
        ])->assertCreated();

        return Payment::first();
    }

    private function pay(Payment $p): void
    {
        $this->postJson('/api/payments/callback', ['reference' => $p->reference, 'status' => 'paid', 'amount_cents' => $p->total_cents, 'signature' => MockGateway::sign($p->reference, 'paid', $p->total_cents)])->assertOk();
    }

    public function test_the_staff_email_carries_every_detail_and_the_logo(): void
    {
        $p = $this->book();
        $this->pay($p);
        $mail = EmailLog::where('kind', 'staff_booking_paid')->first();

        $this->assertSame('staff@example.com', $mail->to_email);
        foreach (['Anna Keller', 'Min-jun Park', 'anna@example.com', 'minjun@example.com', '+41 79 123 45 67', 'Female', '1988-04-12', 'Switzerland', 'X1234567', 'M98765432',
            'Google search', 'Vegetarian meals please', 'Extra night in Kathmandu', 'USD 3,110.00', 'Trip total', 'Card processing fee', 'USD 646.88', $p->reference, $p->booking->reference,
            'Open the booking in the dashboard'] as $needle) {
            $this->assertStringContainsString($needle, $mail->body_html, "missing: $needle");
        }
        $this->assertStringContainsString('images/email-logo.png', $mail->body_html);
        $this->assertStringContainsString('New booking '.$p->booking->reference, $mail->subject);
    }

    public function test_each_traveler_card_has_the_terms_and_conditions_agreement_with_the_full_address(): void
    {
        $p = $this->book();
        $this->pay($p);
        $url = rtrim((string) config('app.frontend_url'), '/').'/terms-and-conditions/';
        foreach (['staff_booking_paid', 'booking_paid'] as $kind) {
            $html = EmailLog::where('kind', $kind)->first()?->body_html;
            if ($html === null) {
                continue;
            }
            $this->assertSame(2, substr_count($html, "I agree to Ace the Himalaya's Terms and Conditions") + substr_count($html, 'I agree to Ace the Himalaya&#039;s Terms and Conditions'), "$kind: one agreement per traveler");
            $this->assertSame(2, substr_count($html, '>'.$url.'</a>'), "$kind: the full address under each");
            $this->assertSame(2, substr_count($html, 'I agree to Terms and Conditions'), "$kind: the agreement line under each");
        }
    }

    public function test_the_traveler_email_has_the_details_but_hides_most_of_the_passport_number(): void
    {
        $this->pay($this->book());
        $mail = EmailLog::where('kind', 'booking_paid')->first();

        $this->assertSame('anna@example.com', $mail->to_email);
        foreach (['Anna Keller', 'Min-jun Park', 'minjun@example.com', '1988-04-12', 'Extra night in Kathmandu', 'USD 646.88', 'Balance still due'] as $needle) {
            $this->assertStringContainsString($needle, $mail->body_html, "missing: $needle");
        }
        $this->assertStringNotContainsString('X1234567', $mail->body_html);
        $this->assertStringContainsString('••••567', $mail->body_html);
        $this->assertStringContainsString('images/email-logo.png', $mail->body_html);
    }

    public function test_no_merge_tag_is_left_unfilled(): void
    {
        $this->pay($this->book());
        foreach (EmailLog::whereIn('kind', ['booking_paid', 'staff_booking_paid'])->get() as $m) {
            $this->assertDoesNotMatchRegularExpression('/\{[a-z_]+\}/', $m->subject.strip_tags($m->body_html));
        }
    }

    public function test_an_edited_template_changes_the_next_email(): void
    {
        $p = $this->book();
        $t = EmailTemplate::forKey('booking_paid');
        $t->update(['subject' => 'Hello {first_name}, ref {booking_reference}', 'body' => '<p>Custom words about {trip}.</p>{travelers_masked}', 'to' => '{email}, accounts@example.com']);
        $this->pay($p);

        $mails = EmailLog::where('kind', 'booking_paid')->get();
        $this->assertEqualsCanonicalizing(['anna@example.com', 'accounts@example.com'], $mails->pluck('to_email')->all());
        $this->assertSame('Hello Anna, ref '.$p->booking->reference, $mails->first()->subject);
        $this->assertStringContainsString('Custom words about Everest Base Camp Trek.', $mails->first()->body_html);
        $this->assertStringContainsString('Traveler Information', $mails->first()->body_html);   // each card is headed like the booking form
        $this->assertStringContainsString('Full name', $mails->first()->body_html);   // the name is a field inside the card, not the heading
        $this->assertStringContainsString('Lead traveler', $mails->first()->body_html);
        $this->assertStringNotContainsString('Balance still due', $mails->first()->body_html);
    }

    public function test_a_switched_off_template_sends_nothing(): void
    {
        $p = $this->book();
        EmailTemplate::forKey('staff_booking_paid')->update(['is_active' => false]);
        $this->pay($p);
        $this->assertSame(0, EmailLog::where('kind', 'staff_booking_paid')->count());
        $this->assertSame(1, EmailLog::where('kind', 'booking_paid')->count());
    }

    public function test_a_failed_or_cancelled_payment_tells_the_traveler_we_have_their_details_and_alerts_the_team(): void
    {
        foreach (['failed' => 'Card declined', 'cancelled' => null] as $status => $reason) {
            EmailLog::query()->delete();
            $p = $this->book();
            $this->postJson('/api/payments/callback', ['reference' => $p->reference, 'status' => $status, 'amount_cents' => $p->total_cents, 'reason' => $reason, 'signature' => MockGateway::sign($p->reference, $status, $p->total_cents)]);

            $mail = EmailLog::where('kind', 'payment_failed')->first();
            $this->assertSame('anna@example.com', $mail->to_email);
            $this->assertStringContainsString('We have your information', $mail->subject);
            $this->assertStringContainsString('no money was taken', strtolower($mail->body_html));
            $this->assertStringContainsString('alternative payment method', $mail->body_html);
            $this->assertStringNotContainsString('Try booking again', $mail->body_html);   // no retry button
            $this->assertStringNotContainsString($p->booking->reference, $mail->body_html);
            $this->assertStringContainsString('images/email-logo.png', $mail->body_html);

            $staff = EmailLog::where('kind', 'staff_payment_failed')->first();   // the team must call them
            $this->assertNotNull($staff);
            $this->assertStringContainsString('Follow up needed', $staff->subject);
            $this->assertStringContainsString($p->booking->reference, $staff->body_html);
        }
    }

    public function test_the_amount_is_only_called_charged_when_the_money_was_taken(): void
    {
        $p = $this->book();
        $p->update(['status' => 'failed']);
        $html = BookingMerge::paymentDetails($p).BookingMerge::priceBreakdown($p);
        $this->assertStringContainsString('Amount attempted (not charged)', $html);
        $this->assertStringContainsString('Card total (not charged)', $html);
        $this->assertStringNotContainsString('Amount charged', $html);
        $this->assertStringNotContainsString('Charged to the card', $html);

        foreach (['captured', 'refunded'] as $status) {
            $p->update(['status' => $status]);
            $html = BookingMerge::paymentDetails($p).BookingMerge::priceBreakdown($p);
            $this->assertStringContainsString('Amount charged', $html);
            $this->assertStringContainsString('Charged to the card', $html);
        }
    }

    public function test_a_booking_with_a_failed_payment_is_marked_for_follow_up_until_it_is_paid(): void
    {
        $p = $this->book();
        $this->assertFalse($p->booking->fresh('payments')->requiresFollowUp());   // still waiting for the bank

        $this->postJson('/api/payments/callback', ['reference' => $p->reference, 'status' => 'failed', 'amount_cents' => $p->total_cents, 'reason' => 'x', 'signature' => MockGateway::sign($p->reference, 'failed', $p->total_cents)]);
        $this->assertTrue($p->booking->fresh('payments')->requiresFollowUp());
        $this->assertSame(1, \App\Models\Booking::needsFollowUp()->count());
        $this->assertSame('pending', $p->booking->fresh()->status);   // nothing is cleared or cancelled

        $this->pay($p);   // a late success from the bank
        $this->assertFalse($p->booking->fresh('payments')->requiresFollowUp());
    }

    public function test_the_logo_file_exists(): void
    {
        $this->assertFileExists(public_path('images/email-logo.png'));
    }

    public function test_the_booking_emails_screen_edits_resets_and_sends_a_test(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'email' => 'me@example.com']));
        Filament::setCurrentPanel('admin');
        $p = $this->book();
        $this->pay($p);

        Livewire::test(ListEmailTemplates::class)->assertSuccessful()->assertCountTableRecords(7);
        $t = EmailTemplate::forKey('booking_paid');

        $page = Livewire::test(EditEmailTemplate::class, ['record' => $t->id])->assertSuccessful();
        $page->fillForm(['subject' => 'Edited subject {trip}'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Edited subject {trip}', $t->fresh()->subject);

        $page->callAction('preview')->assertSuccessful();
        $page->callAction('test');
        $this->assertSame('me@example.com', EmailLog::where('kind', 'test')->value('to_email'));
        $this->assertStringStartsWith('[Test] Edited subject Everest Base Camp Trek', EmailLog::where('kind', 'test')->value('subject'));

        $page->callAction('reset');
        $this->assertSame('Your deposit is received: {trip}', $t->fresh()->subject);
    }
}
