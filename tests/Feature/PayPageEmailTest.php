<?php

namespace Tests\Feature;

use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\Payment;
use App\Models\Setting;
use App\Payments\GatewayResult;
use App\Payments\PaymentProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayPageEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['payments.gateway' => 'mock', 'mail.default' => 'array']);
        Setting::create(['key' => 'staff_notification_email', 'value' => 'staff@example.com']);
    }

    private function payment(): Payment
    {
        return Payment::create([
            'reference' => 'PAY-T1', 'kind' => 'pay_page', 'status' => 'initiated', 'provider' => 'mock', 'currency' => 'USD',
            'amount_cents' => 25000, 'fee_cents' => 875, 'total_cents' => 25875,
            'payer_name' => 'Jo Walker', 'payer_email' => 'jo@example.com', 'payer_country' => 'UK', 'purpose' => 'Airport pickup', 'note' => 'Please confirm by email',
        ]);
    }

    public function test_a_paid_payment_page_payment_emails_the_payer_a_receipt_and_the_team(): void
    {
        $p = $this->payment();
        (new PaymentProcessor)->apply(new GatewayResult(GatewayResult::PAID, 'PAY-T1', 25875, 'BANK1'));
        $logs = EmailLog::where('payment_id', $p->id)->get();
        $this->assertEqualsCanonicalizing(['pay_receipt:jo@example.com', 'staff_pay_paid:staff@example.com'], $logs->map(fn ($l) => $l->kind.':'.$l->to_email)->all());
        $this->assertNull($logs->first()->booking_id);
        $receipt = $logs->firstWhere('kind', 'pay_receipt');
        $this->assertStringContainsString('Airport pickup', $receipt->body_html);
        $this->assertStringContainsString('USD 258.75', $receipt->body_html);
        $this->assertStringNotContainsString('REF ID', $receipt->body_html);
        $this->assertStringContainsString('Please confirm by email', $logs->firstWhere('kind', 'staff_pay_paid')->body_html);
    }

    public function test_a_repeated_callback_sends_nothing_twice(): void
    {
        $p = $this->payment();
        $r = new GatewayResult(GatewayResult::PAID, 'PAY-T1', 25875, 'BANK1');
        (new PaymentProcessor)->apply($r);
        (new PaymentProcessor)->apply($r);
        $this->assertSame(2, EmailLog::where('payment_id', $p->id)->count());
    }

    public function test_a_failed_payment_emails_only_the_team(): void
    {
        $p = $this->payment();
        (new PaymentProcessor)->apply(new GatewayResult(GatewayResult::CANCELLED, 'PAY-T1'));
        $logs = EmailLog::where('payment_id', $p->id)->get();
        $this->assertSame(['staff_pay_failed:staff@example.com'], $logs->map(fn ($l) => $l->kind.':'.$l->to_email)->all());
        $this->assertStringContainsString('Cancelled by the customer', $logs->first()->body_html);
    }

    public function test_an_abandoned_payment_sends_nothing(): void
    {
        $p = $this->payment();
        $this->assertTrue((new PaymentProcessor)->abandon($p));
        $this->assertSame(0, EmailLog::count());
    }

    public function test_a_switched_off_template_sends_nothing(): void
    {
        $p = $this->payment();
        EmailTemplate::forKey('pay_receipt')->update(['is_active' => false]);
        (new PaymentProcessor)->apply(new GatewayResult(GatewayResult::PAID, 'PAY-T1', 25875, 'BANK1'));
        $this->assertSame(['staff_pay_paid'], EmailLog::where('payment_id', $p->id)->pluck('kind')->all());
    }
}
