<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Payments\Gateway;
use App\Payments\GatewayResult;
use App\Payments\HblGateway;
use App\Payments\Hbl\HblJose;
use App\Payments\InvalidCallback;
use App\Payments\MockGateway;
use App\Payments\PaymentProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakePaco;
use Tests\TestCase;

/** The HBL adapter, against a stand-in for HBL's payment API (Tests\Support\FakePaco) that speaks the real message format. */
class HblGatewayTest extends TestCase
{
    use RefreshDatabase;

    private FakePaco $paco;

    protected function setUp(): void
    {
        parent::setUp();
        FakePaco::configure();
        config(['app.frontend_url' => 'https://site.test', 'app.url' => 'https://api.site.test']);
        $this->paco = (new FakePaco)->install();
    }

    private function payment(array $over = []): Payment
    {
        return Payment::create($over + ['reference' => 'PAY-231123-ABCDE', 'kind' => 'pay_page', 'amount_cents' => 1000, 'fee_cents' => 35, 'total_cents' => 1035, 'currency' => 'USD',
            'status' => 'initiated', 'provider' => 'hbl', 'payer_name' => 'Anna Keller', 'payer_email' => 'anna@example.com', 'purpose' => 'Test']);
    }

    private function answer(string $path, mixed $body): void
    {
        $this->paco->answers[$path] = $body;
    }

    private function inquiryReturns(?string $status, ?string $step = null, ?int $cents = 1035, array $more = [], string $order = 'PAY-231123-ABCDE'): void
    {
        $this->answer('/api/1.0/Inquiry/transactionList', FakePaco::inquiryAnswer($order, $status, $step, $cents, $more));
    }

    public function test_it_is_used_only_when_the_hbl_gateway_is_chosen(): void
    {
        config(['payments.gateway' => 'mock']);
        $this->assertInstanceOf(MockGateway::class, app(Gateway::class));
        config(['payments.gateway' => 'hbl']);
        $this->assertInstanceOf(HblGateway::class, app(Gateway::class));
        $this->assertSame('hbl', app(Gateway::class)->name());
    }

    public function test_start_asks_hbl_for_a_payment_page_in_the_format_hbl_expects(): void
    {
        $this->answer('/api/1.0/Payment/prePaymentUi', FakePaco::pageAnswer('https://pay.paco.test/payment/credit-card?pid=abc', 'ctrl-77'));
        $p = $this->payment();

        $page = (new HblGateway)->start($p, 'Everest Base Camp Trek');

        $this->assertSame('https://pay.paco.test/payment/credit-card?pid=abc', $page['url']);
        $this->assertSame('ctrl-77', $page['ref']);
        $this->assertSame('ctrl-77', $p->provider_data['controller_internal_id']);   // kept for the inquiry

        $sent = $this->paco->received[0];
        $this->assertSame('/api/1.0/Payment/prePaymentUi', $sent['path']);
        $req = $sent['claims']['request'];
        $this->assertSame('PAY-231123-ABCDE', $req['orderNo']);                   // our own payment reference is the order number
        $this->assertSame('9100000001', $req['officeId']);
        $this->assertSame('000000001035', $req['transactionAmount']['amountText']); // cents as 12 digits
        $this->assertEquals(10.35, $req['transactionAmount']['amount']);
        $this->assertSame('USD', $req['transactionAmount']['currencyCode']);
        $this->assertSame('Y', $req['request3dsFlag']);
        $this->assertSame('Everest Base Camp Trek', $req['productDescription']);
        $this->assertSame('https://site.test/booking/result?ref=PAY-231123-ABCDE', $req['notificationURLs']['confirmationURL']);
        $this->assertSame($req['notificationURLs']['confirmationURL'], $req['notificationURLs']['failedURL']);
        $this->assertSame('https://api.site.test/api/payments/callback', $req['notificationURLs']['backendURL']);
        $this->assertSame(FakePaco::API_KEY, $sent['claims']['CompanyApiKey']);
        $this->assertSame('PacoAudience', $sent['claims']['aud']);
        $this->assertGreaterThan(time(), $sent['claims']['exp']);
        $this->assertSame('kid-123', $this->paco->lastJweHeader['kid']);
        $this->assertSame(['alg' => 'RSA-OAEP', 'enc' => 'A128CBC-HS256'], array_intersect_key($this->paco->lastJweHeader, ['alg' => 1, 'enc' => 1]));

        Http::assertSent(fn (Request $r) => $r->hasHeader('CompanyApiKey', FakePaco::API_KEY) && $r->hasHeader('Content-Type', 'application/jose') && $r->hasHeader('Accept', 'application/jose') && ! $r->hasHeader('User-Agent'));
        // no card data and no more personal data than the name goes to the bank's request
        $this->assertStringNotContainsString('anna@example.com', json_encode($sent['claims']));
    }

    public function test_a_failed_start_gives_a_clear_error(): void
    {
        $p = $this->payment();

        $this->answer('/api/1.0/Payment/prePaymentUi', ['response' => ['Data' => null, 'ApiResponse' => ['ResponseCode' => 'PC-E0001', 'ResponseDescription' => 'Invalid office']]]);
        try {
            (new HblGateway)->start($p, 'X');
            $this->fail('no page: should throw');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('did not give a payment page', $e->getMessage());
            $this->assertStringContainsString('Invalid office', $e->getMessage());
        }

        $this->answer('/api/1.0/Payment/prePaymentUi', Http::response('Bad request body', 400));
        $this->expectExceptionMessageMatches('/HTTP 400: Bad request body/');
        (new HblGateway)->start($p, 'X');
    }

    public function test_an_answer_that_is_not_genuinely_from_hbl_is_refused(): void
    {
        $p = $this->payment();
        $ok = FakePaco::pageAnswer();
        $cases = [
            'signed with another key' => fn () => $this->paco->seal($ok, [], 'merchant-sign'),
            'another issuer' => fn () => $this->paco->seal($ok, ['iss' => 'Somebody']),
            'meant for another merchant' => fn () => $this->paco->seal($ok, ['aud' => 'another-merchant']),
            'expired' => fn () => $this->paco->seal($ok, ['exp' => time() - 4000, 'nbf' => time() - 8000, 'iat' => time() - 8000]),
            'not a token' => fn () => 'plain text',
        ];
        foreach ($cases as $name => $body) {
            $this->paco->answers['/api/1.0/Payment/prePaymentUi'] = Http::response($body(), 200);
            try {
                (new HblGateway)->start($p, 'X');
                $this->fail("{$name}: should be refused");
            } catch (\Throwable $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_inquiry_is_sent_and_read(): void
    {
        $p = $this->payment(['provider_data' => ['controller_internal_id' => 'ctrl-0001']]);
        $this->inquiryReturns('A', 'PA');

        $r = (new HblGateway)->inquire($p);

        $req = $this->paco->received[0]['claims']['request'];
        $this->assertSame('/api/1.0/Inquiry/transactionList', $this->paco->received[0]['path']);
        $this->assertSame(['PAY-231123-ABCDE'], $req['advSearchParams']['orderNo']);
        $this->assertSame(['9100000001'], $req['advSearchParams']['officeId']);
        $this->assertNull($req['advSearchParams']['controllerInternalID']);   // HBL's demo answers HTTP 400 "AdvSearchParams are missing" when it is filled in

        $this->assertSame(GatewayResult::PAID, $r->status);
        $this->assertSame('PAY-231123-ABCDE', $r->reference);
        $this->assertSame(1035, $r->amountCents);
        $this->assertSame('INV-1', $r->providerRef);
    }

    public function test_the_status_codes_of_hbl_are_read_as_documented(): void
    {
        $p = $this->payment();
        $read = function (?string $status, ?string $step = null, array $more = []) use ($p) {
            $this->inquiryReturns($status, $step, 1035, $more);

            return (new HblGateway)->inquire($p);
        };

        // the 2C2P Core Payment API guide, "Payment Status"
        $this->assertSame(GatewayResult::PAID, $read('A', 'PA')->status);        // approved: the card is charged
        $this->assertSame(GatewayResult::PAID, $read('S', 'ST')->status);        // settled: approved earlier, the money is credited
        $this->assertSame(GatewayResult::CANCELLED, $read('C', 'AB')->status);   // cancelled by the customer
        $this->assertSame(GatewayResult::FAILED, $read('F')->status);            // rejected
        $this->assertSame(GatewayResult::FAILED, $read('E')->status);            // expired
        $this->assertSame(GatewayResult::FAILED, $read('V')->status);            // voided
        foreach ([null, 'PCPS', 'I', 'P', 'R', 'Q'] as $pending) {                // pre-stage, initial, pending payment, refunded, and a code we do not know
            $this->assertSame(GatewayResult::PENDING, $read($pending, 'GP')->status, (string) $pending);
        }
        $this->assertSame('Q', $read('Q')->reason);
        $this->assertSame(GatewayResult::PAID, $read('a')->status);              // any case
        $this->assertSame(GatewayResult::PENDING, $read('Success')->status);     // words are not HBL's codes

        $failed = $read('F', null, ['FailedReason' => 'Insufficient funds']);
        $this->assertSame('Insufficient funds', $failed->reason);

        config(['payments.hbl.paid_statuses' => 'xyz']);                          // the codes are settings (.env), in case HBL changes them
        $this->assertSame(GatewayResult::PAID, $read('XYZ')->status);
        $this->assertSame(GatewayResult::PENDING, $read('A')->status);

        // an answer that is about another order is not ours
        $this->inquiryReturns('A', null, 1035, [], 'PAY-OTHER');
        $this->assertSame(GatewayResult::PENDING, (new HblGateway)->inquire($p)->status);
    }

    public function test_hbls_error_answers_are_read_and_a_payment_it_does_not_know_yet_is_pending(): void
    {
        $p = $this->payment();
        $err = fn (string $code, string $text) => $this->paco->seal(['response' => ['ApiResponse' => ['ResponseCode' => $code, 'ResponseDescription' => $text]]]);

        $this->answer('/api/1.0/Inquiry/transactionList', Http::response($err('PC-B050013', 'Payment is not found'), 400));
        $r = (new HblGateway)->inquire($p);
        $this->assertSame(GatewayResult::PENDING, $r->status);

        $this->answer('/api/1.0/Inquiry/transactionList', Http::response($err('PC-B050406', 'Office is unavailable.'), 400));
        try {
            (new HblGateway)->inquire($p);
            $this->fail('should throw');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('HTTP 400: PC-B050406 Office is unavailable.', $e->getMessage());   // the reason in words, not a coded blob
        }
    }

    public function test_the_request_follows_the_limits_of_the_api(): void
    {
        $this->answer('/api/1.0/Payment/prePaymentUi', FakePaco::pageAnswer());
        config(['payments.hbl.payment_expiry_minutes' => 90, 'payments.hbl.auto_redirect_seconds' => 3, 'payments.hbl.three_ds' => 'Y-Strict']);

        (new HblGateway)->start($this->payment(), str_repeat('Everest ', 12));   // a long trip name

        $req = $this->paco->received[0]['claims']['request'];
        $this->assertLessThanOrEqual(50, mb_strlen($req['productDescription']));   // HBL takes 50 characters at most
        $this->assertLessThanOrEqual(40, mb_strlen($req['orderNo']));
        $this->assertSame('Y-Strict', $req['request3dsFlag']);
        $this->assertSame(3, $req['autoRedirectDelayTimer']);
        $minutes = (strtotime($req['paymentExpiryDateTime']) - time()) / 60;
        $this->assertEqualsWithDelta(90, $minutes, 1);   // the payment page expires after the time we choose, not HBL's 24 hours
        foreach ($req['customFieldList'] as $f) {
            $this->assertLessThanOrEqual(30, mb_strlen($f['fieldName']));
            $this->assertLessThanOrEqual(500, mb_strlen($f['fieldValue']));
        }
        $this->assertSame(array_unique(array_column($req['customFieldList'], 'fieldName')), array_column($req['customFieldList'], 'fieldName'));   // names are unique

        config(['payments.hbl.three_ds' => 'N']);
        (new HblGateway)->start($this->payment(['reference' => 'PAY-231123-NO3DS']), 'X');
        $this->assertSame('N', $this->paco->received[1]['claims']['request']['request3dsFlag']);
    }

    public function test_the_inquiry_is_logged_without_card_data(): void
    {
        $p = $this->payment();
        $this->inquiryReturns('PCPS', 'GP', 1035, ['PspCardNumber' => '411111******1111', 'CreditCardDetails' => ['maskedPan' => '411111******1111', 'cardHolder' => 'Anna'], 'ApprovalCode' => 'A123']);

        (new HblGateway)->inquire($p);

        $log = json_encode($p->logs()->latest('id')->first()->payload);
        $this->assertStringContainsString('PCPS', $log);
        $this->assertStringNotContainsString('411111', $log);
        $this->assertStringNotContainsString('Anna', $log);
        $this->assertStringContainsString('[hidden]', $log);
    }

    public function test_the_notification_is_never_believed_only_hbls_answer_counts(): void
    {
        $p = $this->payment();
        $gateway = new HblGateway;

        // the notification says "success" but HBL says the payment is not paid: nothing is paid
        $this->inquiryReturns('C', 'AB');
        $forged = HttpRequest::create('/api/payments/callback', 'POST', ['orderNo' => 'PAY-231123-ABCDE', 'status' => 'success', 'paymentStatus' => 'Success']);
        $r = $gateway->parseCallback($forged);
        $this->assertSame(GatewayResult::CANCELLED, $r->status);
        (new PaymentProcessor)->apply($r, 'callback');
        $this->assertSame('failed', $p->fresh()->status);   // our word for a payment that did not go through

        // and when HBL says it is paid, it is paid (found by the order number in the notification, in any of the usual places)
        $p2 = $this->payment(['reference' => 'PAY-231123-FGHIJ']);
        $this->inquiryReturns('A', 'PA', 1035, [], 'PAY-231123-FGHIJ');
        foreach (['orderNo', 'paymentResponse.orderNo', 'response.Data.orderNo', 'data.paymentResult.orderNo'] as $path) {   // the last is the shape in HBL's guide
            $body = [];
            data_set($body, $path, 'PAY-231123-FGHIJ');
            $this->assertSame(GatewayResult::PAID, $gateway->parseCallback(HttpRequest::create('/x', 'POST', $body))->status, $path);
        }
        $json = HttpRequest::create('/x', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['orderNo' => 'PAY-231123-FGHIJ']));
        $this->assertSame(GatewayResult::PAID, $gateway->parseCallback($json)->status);
        (new PaymentProcessor)->apply($gateway->parseCallback($json), 'callback');
        $this->assertSame('captured', $p2->fresh()->status);
    }

    public function test_an_encrypted_notification_is_opened_and_an_untrustworthy_one_is_refused(): void
    {
        $p = $this->payment();
        $this->inquiryReturns('A', 'PA');
        $gateway = new HblGateway;

        $token = $this->paco->seal(['data' => ['paymentResult' => ['orderNo' => 'PAY-231123-ABCDE', 'paymentStatusInfo' => ['paymentStatus' => 'A', 'paymentStep' => 'PA']]]], ['aud' => 'whatever', 'iss' => 'whoever']);   // as in HBL's guide; its claims are not what we rely on
        $this->assertSame(GatewayResult::PAID, $gateway->parseCallback(HttpRequest::create('/x', 'POST', [], [], [], [], $token))->status);

        $forgedToken = $this->paco->seal(['response' => ['orderNo' => 'PAY-231123-ABCDE']], [], 'merchant-sign');   // not signed by HBL
        foreach ([$forgedToken, 'a.b.c.d.e', 'garbage', ''] as $body) {
            try {
                $gateway->parseCallback(HttpRequest::create('/x', 'POST', [], [], [], [], $body));
                $this->fail('should be refused');
            } catch (InvalidCallback $e) {
                $this->addToAssertionCount(1);
            }
        }
        foreach ([['orderNo' => 'NOT-OURS'], ['orderNo' => ''], []] as $data) {   // an order we do not know
            try {
                $gateway->parseCallback(HttpRequest::create('/x', 'POST', $data));
                $this->fail('should be refused');
            } catch (InvalidCallback $e) {
                $this->assertSame('Unknown order', $e->getMessage());
            }
        }
        $this->assertSame('initiated', $p->fresh()->status);

        // a payment of another provider is not touched by an HBL notification
        $mock = $this->payment(['reference' => 'PAY-231123-MOCK1', 'provider' => 'mock']);
        $this->expectException(InvalidCallback::class);
        $gateway->parseCallback(HttpRequest::create('/x', 'POST', ['orderNo' => $mock->reference]));
    }

    public function test_the_callback_route_answers_the_bank_and_changes_the_payment_once(): void
    {
        $p = $this->payment();
        $this->inquiryReturns('A', 'PA');

        $this->postJson('/api/payments/callback', ['orderNo' => $p->reference, 'status' => 'whatever'])->assertOk();
        $this->assertSame('captured', $p->fresh()->status);
        $this->assertNotNull($p->fresh()->paid_at);

        $this->postJson('/api/payments/callback', ['orderNo' => $p->reference])->assertOk();   // sent twice: nothing changes twice
        $this->assertGreaterThanOrEqual(1, $p->logs()->where('direction', 'callback')->count());
        $this->assertSame('captured', $p->fresh()->status);

        $this->postJson('/api/payments/callback', ['orderNo' => 'UNKNOWN'])->assertStatus(400);
        $this->postJson('/api/payments/callback', ['nothing' => 'here'])->assertStatus(400);
    }

    public function test_an_amount_that_differs_from_ours_is_flagged_for_staff(): void
    {
        $p = $this->payment();
        $this->inquiryReturns('A', 'PA', 999);

        (new PaymentProcessor)->apply((new HblGateway)->inquire($p), 'inquiry');

        $p = $p->fresh();
        $this->assertSame('captured', $p->status);
        $this->assertTrue($p->needs_review);
        $this->assertStringContainsString('999', (string) $p->note);
    }

    public function test_the_result_page_asks_the_bank_when_the_notification_has_not_come_yet(): void
    {
        $p = $this->payment();
        $this->inquiryReturns('PCPS', 'GP');

        $this->getJson('/api/payments/'.$p->reference)->assertOk()->assertJson(['payment' => 'initiated']);
        $this->assertCount(1, $this->paco->received);

        // asked again at once: not asked of the bank again (at most every 8 seconds)
        $this->getJson('/api/payments/'.$p->reference)->assertOk();
        $this->assertCount(1, $this->paco->received);

        // the bank now says it is paid: the next look (after the pause) shows the real result
        $this->inquiryReturns('A', 'PA');
        $this->travel(10)->seconds();
        $this->getJson('/api/payments/'.$p->reference)->assertOk()->assertJson(['payment' => 'captured', 'paid_cents' => 1035]);
    }

    public function test_the_result_page_never_asks_the_bank_for_a_payment_that_is_settled_or_of_another_provider(): void
    {
        $paid = $this->payment(['status' => 'captured']);
        $mock = $this->payment(['reference' => 'PAY-231123-MOCK2', 'provider' => 'mock']);

        $this->getJson('/api/payments/'.$paid->reference)->assertOk()->assertJson(['payment' => 'captured']);
        $this->getJson('/api/payments/'.$mock->reference)->assertOk()->assertJson(['payment' => 'initiated']);

        $this->assertCount(0, $this->paco->received);
    }

    public function test_a_failing_bank_does_not_break_the_result_page(): void
    {
        $p = $this->payment();
        $this->paco->answers['/api/1.0/Inquiry/transactionList'] = Http::response('boom', 500);

        $this->getJson('/api/payments/'.$p->reference)->assertOk()->assertJson(['payment' => 'initiated']);
    }

    public function test_keys_can_be_given_as_pem_or_as_bare_base64(): void
    {
        $bare = fn (string $pem) => preg_replace('/-----[A-Z ]+-----|\s+/', '', $pem);   // as HBL hands them out: one line of base64
        FakePaco::configure([
            'merchant_signing_private_key' => $bare(FakePaco::keyPair('merchant-sign')['private']),
            'merchant_decryption_private_key' => str_replace("\n", '\\n', FakePaco::keyPair('merchant-decrypt')['private']),   // PEM typed on one line with \n
            'paco_encryption_public_key' => $bare(FakePaco::keyPair('paco-encrypt')['public']),
            'paco_signing_public_key' => FakePaco::keyPair('paco-sign')['public'],
        ]);
        $this->answer('/api/1.0/Payment/prePaymentUi', FakePaco::pageAnswer());

        $this->assertSame('https://pay.paco.test/payment/credit-card?pid=abc', (new HblGateway)->start($this->payment(), 'X')['url']);
    }

    public function test_missing_settings_give_a_clear_error_and_do_not_affect_anything_else(): void
    {
        config(['payments.hbl.merchant_signing_private_key' => null]);
        try {
            (new HblGateway)->start($this->payment(), 'X');
            $this->fail('should throw');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('merchant_signing_private_key', $e->getMessage());
        }

        config(['payments.hbl.api_key' => null, 'payments.hbl.merchant_signing_private_key' => FakePaco::keyPair('merchant-sign')['private']]);
        $this->expectExceptionMessageMatches('/api_key/');
        (new HblGateway)->inquire($this->payment(['reference' => 'PAY-231123-ZZZZZ']));
    }

    public function test_the_jose_layer_round_trips_and_rejects_tampering(): void
    {
        $jose = new HblJose([
            'merchant_signing_private_key' => FakePaco::keyPair('merchant-sign')['private'], 'merchant_decryption_private_key' => FakePaco::keyPair('merchant-decrypt')['private'],
            'paco_encryption_public_key' => FakePaco::keyPair('paco-encrypt')['public'], 'paco_signing_public_key' => FakePaco::keyPair('paco-sign')['public'],
            'encryption_key_id' => 'k', 'audience' => 'PacoAudience', 'issuer' => 'PacoIssuer', 'api_key' => FakePaco::API_KEY,
        ]);
        $sealed = $jose->seal(['hello' => 'wörld ✓', 'n' => 5]);
        $this->assertSame(4, substr_count($sealed, '.'), 'five parts: an encrypted token');
        $this->assertSame('wörld ✓', $this->paco->open($sealed)['hello']);   // HBL can read what we seal (and checks our signature)

        $answer = $this->paco->seal(['x' => 1]);
        $this->assertSame(1, $jose->open($answer)['x']);
        $this->expectException(\Throwable::class);
        $jose->open(substr($answer, 0, -4).'AAAA');   // a changed token
    }
}
