<?php

namespace Tests\Feature;

use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Support\FakePaco;
use Tests\TestCase;

/** The scheduled check of open payments: it keeps asking HBL until the payment is 3 hours old, then closes what was never completed. */
class PaymentInquiryJobTest extends TestCase
{
    use RefreshDatabase;

    private FakePaco $paco;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        FakePaco::configure();
        $this->paco = (new FakePaco)->install();
    }

    private function open(int $minutesOld, string $ref = 'PAY-231123-ABCDE', array $over = []): Payment
    {
        $p = Payment::create($over + ['reference' => $ref, 'kind' => 'pay_page', 'amount_cents' => 1000, 'fee_cents' => 35, 'total_cents' => 1035, 'currency' => 'USD', 'status' => 'initiated', 'provider' => 'hbl', 'payer_name' => 'Anna', 'purpose' => 'Test']);
        $p->forceFill(['created_at' => now()->subMinutes($minutesOld)])->saveQuietly();

        return $p;
    }

    private function bankSays(?string $status, string $ref = 'PAY-231123-ABCDE'): void
    {
        $this->paco->answers['/api/1.0/Inquiry/transactionList'] = FakePaco::inquiryAnswer($ref, $status, null, 1035);
    }

    public function test_a_payment_is_still_checked_after_the_old_limit_of_twelve_checks_and_a_late_payment_is_found(): void
    {
        $p = $this->open(100, 'PAY-231123-ABCDE', ['inquiry_attempts' => 12]);   // past what the old rule allowed
        $this->bankSays('A');

        $this->artisan('payments:inquire')->assertSuccessful();

        $this->assertSame('captured', $p->fresh()->status);
    }

    public function test_a_payment_not_paid_after_three_hours_is_closed_without_an_email(): void
    {
        $p = $this->open(185);
        $this->bankSays('PCPS');

        $this->artisan('payments:inquire')->expectsOutputToContain('closed 1')->assertSuccessful();

        $p = $p->fresh();
        $this->assertSame('failed', $p->status);
        $this->assertSame('Payment not completed', $p->failure_reason);
        $this->assertNull($p->paid_at);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_a_payment_with_a_status_we_do_not_know_is_not_closed_but_flagged_for_staff(): void
    {
        $p = $this->open(200);
        $this->bankSays('Q');   // could be a charged payment under a code we have not seen

        $this->artisan('payments:inquire')->expectsOutputToContain('closed 0')->assertSuccessful();
        $this->artisan('payments:inquire')->assertSuccessful();   // and asking again does not repeat the note

        $p = $p->fresh();
        $this->assertSame('initiated', $p->status);
        $this->assertTrue($p->needs_review);
        $this->assertSame(1, substr_count((string) $p->note, 'we do not know'));
        $this->assertStringContainsString('"Q"', (string) $p->note);
    }

    public function test_a_payment_that_is_paid_at_the_last_minute_is_captured_not_closed(): void
    {
        $p = $this->open(200);
        $this->bankSays('S');

        $this->artisan('payments:inquire')->assertSuccessful();

        $this->assertSame('captured', $p->fresh()->status);
    }

    public function test_a_payment_is_left_open_while_it_is_younger_than_three_hours(): void
    {
        $p = $this->open(120);
        $this->bankSays('PCPS');

        $this->artisan('payments:inquire')->expectsOutputToContain('closed 0');

        $this->assertSame('initiated', $p->fresh()->status);
        $this->assertCount(1, $this->paco->received);   // it was asked
    }

    public function test_a_payment_is_never_closed_because_hbl_could_not_be_reached(): void
    {
        $p = $this->open(200);
        $this->paco->answers['/api/1.0/Inquiry/transactionList'] = Http::response('down', 503);

        $this->artisan('payments:inquire')->assertSuccessful();

        $this->assertSame('initiated', $p->fresh()->status);   // checked again in 5 minutes
    }

    public function test_a_very_new_payment_is_not_asked_about_yet(): void
    {
        $this->open(4);
        $this->bankSays('PCPS');

        $this->artisan('payments:inquire')->assertSuccessful();

        $this->assertCount(0, $this->paco->received);
    }

    public function test_closing_does_not_undo_a_payment_that_was_captured_in_the_meantime(): void
    {
        $p = $this->open(200);
        $stale = Payment::find($p->id);                     // what the job read earlier
        $p->update(['status' => 'captured', 'paid_at' => now()]);   // a callback captured it a moment ago

        $this->assertFalse((new \App\Payments\PaymentProcessor)->abandon($stale));
        $this->assertSame('captured', $p->fresh()->status);
    }
}
