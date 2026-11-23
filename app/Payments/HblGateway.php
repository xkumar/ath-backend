<?php

namespace App\Payments;

use App\Models\Payment;
use App\Payments\Hbl\HblInquiryReader;
use App\Payments\Hbl\HblJose;
use App\Payments\Hbl\HblRequestFailed;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Himalayan Bank (2C2P PACO) adapter. The customer pays on HBL's own page, so no card data touches this server.
 *   start()          asks HBL for a payment page (POST /api/1.0/Payment/prePaymentUi) and returns its address
 *   parseCallback()  HBL's server-to-server notification is only a prompt: the real outcome is always asked from HBL (an inquiry),
 *                    so a forged or altered call can never mark a payment paid
 *   inquire()        asks HBL what happened to a payment (POST /api/1.0/Inquiry/transactionList)
 * Settings: config/payments.php > hbl (from .env). The message format is in Hbl/HblJose.
 */
class HblGateway implements Gateway
{
    private ?HblJose $jose;

    public function __construct(?HblJose $jose = null)
    {
        $this->jose = $jose;
    }

    public function name(): string
    {
        return 'hbl';
    }

    private function cfg(string $key): mixed
    {
        return config("payments.hbl.{$key}");
    }

    private function jose(): HblJose
    {
        return $this->jose ??= new HblJose([
            'merchant_signing_private_key' => (string) $this->cfg('merchant_signing_private_key'),
            'merchant_decryption_private_key' => (string) $this->cfg('merchant_decryption_private_key'),
            'paco_encryption_public_key' => (string) $this->cfg('paco_encryption_public_key'),
            'paco_signing_public_key' => (string) $this->cfg('paco_signing_public_key'),
            'encryption_key_id' => $this->cfg('encryption_key_id'),
            'audience' => (string) $this->cfg('audience'),
            'issuer' => (string) $this->cfg('issuer'),
            'api_key' => (string) $this->cfg('api_key'),
        ]);
    }

    /** Wraps a request in the message HBL expects. */
    private function envelope(array $request): array
    {
        $now = now()->utc();

        return [
            'request' => $request,
            'iss' => $this->cfg('api_key'),
            'aud' => $this->cfg('audience'),
            'CompanyApiKey' => $this->cfg('api_key'),
            'iat' => $now->getTimestamp(),
            'nbf' => $now->getTimestamp(),
            'exp' => $now->copy()->addHour()->getTimestamp(),
        ];
    }

    private function apiRequest(): array
    {
        return ['requestMessageID' => (string) Str::uuid(), 'requestDateTime' => now()->utc()->format('Y-m-d\TH:i:s.v\Z'), 'language' => $this->cfg('language')];
    }

    /** Sends one request and gives back what HBL answered (already decrypted and checked). @return array<string, mixed> */
    private function call(string $path, array $request): array
    {
        foreach (['endpoint', 'office_id', 'api_key'] as $need) {
            if (blank($this->cfg($need))) {
                throw new RuntimeException("The HBL setting \"{$need}\" is empty. Add it to the .env file (see .env.example).");
            }
        }
        $res = Http::timeout((int) $this->cfg('timeout'))->connectTimeout(10)
            ->withHeaders(['Accept' => 'application/jose', 'CompanyApiKey' => (string) $this->cfg('api_key')])
            ->withRequestMiddleware(fn ($r) => $r->withoutHeader('User-Agent'))   // HBL's gateway does not want one
            ->withBody($this->jose()->seal($this->envelope($request)), 'application/jose')
            ->post(rtrim((string) $this->cfg('endpoint'), '/').$path);

        if (! $res->successful()) {
            // HBL's error answers are encrypted like the others: open one to give the reason in words (its code and description)
            $why = null;
            try {
                $r = (array) ($this->jose()->open($res->body(), false)['response'] ?? []);
                $api = (array) ($r['ApiResponse'] ?? $r['apiResponse'] ?? []);
                $why = trim(($api['ResponseCode'] ?? $api['responseCode'] ?? '').' '.($api['ResponseDescription'] ?? $api['responseDescription'] ?? '')) ?: null;
            } catch (\Throwable) {
            }

            throw new HblRequestFailed("HBL answered with HTTP {$res->status()}: ".($why ?? Str::limit(preg_replace('/\s+/', ' ', $res->body()) ?? '', 200, '')), $why);
        }

        return $this->jose()->open($res->body());
    }

    public function start(Payment $payment, string $productName): array
    {
        $front = rtrim((string) config('app.frontend_url'), '/').'/booking/result?ref='.urlencode($payment->reference);
        $req = request();

        $decoded = $this->call('/api/1.0/Payment/prePaymentUi', [
            'apiRequest' => $this->apiRequest(),
            'officeId' => (string) $this->cfg('office_id'),
            'orderNo' => $payment->reference,
            'productDescription' => Str::limit($productName !== '' ? $productName : 'Ace the Himalaya', 50, ''),   // HBL accepts 50 characters at most
            'paymentType' => $this->cfg('payment_type'),
            'paymentCategory' => $this->cfg('payment_category'),
            'storeCardDetails' => ['storeCardFlag' => 'N', 'storedCardUniqueID' => (string) Str::uuid()],
            'installmentPaymentDetails' => ['ippFlag' => 'N', 'installmentPeriod' => 0, 'interestType' => null],
            'mcpFlag' => 'N',
            'request3dsFlag' => match (mb_strtolower((string) $this->cfg('three_ds'))) { 'y' => 'Y', 'y-strict' => 'Y-Strict', default => 'N' },
            // after this time the payment page can no longer be used (HBL marks it expired); the customer then starts again
            'paymentExpiryDateTime' => now()->utc()->addMinutes(max(5, (int) $this->cfg('payment_expiry_minutes')))->format('Y-m-d\TH:i:s.v\Z'),
            'autoRedirectDelayTimer' => (int) $this->cfg('auto_redirect_seconds'),
            'transactionAmount' => [
                'amountText' => str_pad((string) (int) $payment->total_cents, 12, '0', STR_PAD_LEFT),   // 1500 cents -> "000000001500"
                'currencyCode' => $payment->currency ?: 'USD',
                'decimalPlaces' => 2,
                'amount' => round($payment->total_cents / 100, 2),
            ],
            'notificationURLs' => [
                // the customer lands on our result page, which shows what the bank told us (the redirect itself never marks anything paid)
                'confirmationURL' => $front,
                'failedURL' => $front,
                'cancellationURL' => $front,
                'backendURL' => rtrim((string) config('app.url'), '/').'/api/payments/callback',
            ],
            'deviceDetails' => [
                'browserIp' => $req?->ip() ?: '127.0.0.1',
                'browser' => $req?->header('Sec-CH-UA') ?: 'Web Browser',
                'browserUserAgent' => Str::limit((string) $req?->userAgent(), 250, ''),
                'mobileDeviceFlag' => $req?->header('Sec-CH-UA-Mobile') === '?1' ? 'Y' : 'N',
            ],
            'customFieldList' => [
                ['fieldName' => 'order_reference', 'fieldValue' => $payment->reference],
                ['fieldName' => 'customer_name', 'fieldValue' => $payment->payer_name ?: 'n/a'],
            ],
        ]);

        $url = Arr::get($decoded, 'response.Data.paymentPage.paymentPageURL');
        if (! is_string($url) || $url === '') {
            $why = HblInquiryReader::read($decoded, $payment->reference)->reason;
            throw new RuntimeException('HBL did not give a payment page.'.($why ? " ({$why})" : ''));
        }

        // kept for the inquiry later
        $internal = Arr::get($decoded, 'response.Data.paymentPage.controllerInternalID') ?? Arr::get($decoded, 'response.Data.paymentIncompleteResult.controllerInternalID');
        if ($internal) {
            $payment->provider_data = array_merge((array) $payment->provider_data, ['controller_internal_id' => $internal]);
        }

        return ['url' => $url, 'ref' => is_string($internal) ? $internal : null];
    }

    public function inquire(Payment $payment): GatewayResult
    {
        try {
            $decoded = $this->inquiryCall($payment);
        } catch (HblRequestFailed $e) {
            // "Payment is not found" (PC-B050013) just after the payment was created: HBL does not know it yet, so it is still pending
            if (str_contains((string) $e->reason, 'PC-B050013')) {
                return new GatewayResult(GatewayResult::PENDING, $payment->reference, null, null, 'HBL does not know this payment yet');
            }
            throw $e;
        }
        $result = HblInquiryReader::read($decoded, $payment->reference);
        // the answer is kept in the payment's log (without card data), so the bank's real wording can be seen
        $payment->logs()->create(['direction' => 'response', 'http_status' => 200, 'payload' => ['inquiry' => $result->raw]]);

        return $result;
    }

    /** @return array<string, mixed> */
    private function inquiryCall(Payment $payment): array
    {
        return $this->call('/api/1.0/Inquiry/transactionList', [
            'apiRequest' => $this->apiRequest(),
            'advSearchParams' => [
                // HBL's inquiry answers "AdvSearchParams are missing" (HTTP 400) when this is filled in, so the order number and office are what we search by
                'controllerInternalID' => null,
                'officeId' => [(string) $this->cfg('office_id')],
                'orderNo' => [$payment->reference],
                'invoiceNo2C2P' => null,
                'fromDate' => '0001-01-01T00:00:00',
                'toDate' => '0001-01-01T00:00:00',
                'amountFrom' => null,
                'amountTo' => null,
            ],
        ]);
    }

    /**
     * HBL's notification names the order; it is never believed. We find our payment by that name and ask HBL for the real outcome.
     * Accepts the notification as JSON, as a form, or as an encrypted token (it is opened and checked when it is one).
     */
    public function parseCallback(Request $request): GatewayResult
    {
        $reference = $this->referenceIn($request);
        $payment = $reference ? Payment::where('reference', $reference)->where('provider', 'hbl')->first() : null;
        if (! $payment) {
            throw new InvalidCallback('Unknown order');
        }

        try {
            return $this->inquire($payment);
        } catch (RuntimeException $e) {
            throw new InvalidCallback('Could not confirm with HBL: '.Str::limit($e->getMessage(), 120));
        }
    }

    private function referenceIn(Request $request): ?string
    {
        // HBL's backend notification is {"data": {"paymentResult": {"orderNo": ...}}}; the other places are for other shapes
        $paths = ['data.paymentResult.orderNo', 'data.orderNo', 'orderNo', 'order_no', 'reference', 'paymentResponse.orderNo', 'response.orderNo', 'response.Data.orderNo', 'request.orderNo', 'Data.orderNo'];
        $find = function (array $data) use ($paths): ?string {
            foreach ($paths as $p) {
                $v = Arr::get($data, $p);
                if (is_string($v) && $v !== '' && strlen($v) <= 64) {
                    return $v;
                }
            }

            return null;
        };

        if ($hit = $find($request->all())) {
            return $hit;
        }
        // an encrypted token, as the whole body or inside a field: open it (this checks HBL's signature) and read the order from it
        $candidates = array_filter(array_merge([trim($request->getContent())], array_map(fn ($v) => is_string($v) ? $v : null, array_values($request->all()))));
        foreach ($candidates as $text) {
            if (is_string($text) && substr_count($text, '.') === 4 && preg_match('/^[\w.\-]+$/', $text)) {
                try {
                    return $find($this->jose()->open($text, false));   // signature checked; what it says is not believed anyway (we ask HBL)
                } catch (\Throwable) {
                    return null;
                }
            }
        }

        return null;
    }
}
