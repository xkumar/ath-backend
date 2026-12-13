<?php

namespace App\Payments;

use App\Models\Payment;
use Illuminate\Http\Request;

/** A fake bank for development and tests. Its page lives at /mock-pay/{reference} and posts a signed callback, as the real bank does. */
class MockGateway implements Gateway
{
    public function name(): string
    {
        return 'mock';
    }

    public function start(Payment $payment, string $productName): array
    {
        // the backend's own address (APP_URL): the request may have come through the website's proxy, whose address has no mock bank page
        return ['url' => rtrim((string) config('app.url'), '/').'/mock-pay/'.$payment->reference, 'ref' => 'MOCK-'.$payment->reference];
    }

    public static function sign(string $reference, string $status, int $amountCents): string
    {
        return hash_hmac('sha256', "$reference|$status|$amountCents", config('payments.mock_secret'));
    }

    public function parseCallback(Request $request): GatewayResult
    {
        // the fake bank can never confirm a payment on the live site, even if it was left switched on there
        if (app()->isProduction()) {
            throw new InvalidCallback('The test payment gateway is off on the live site');
        }
        $ref = (string) $request->input('reference');
        $status = (string) $request->input('status');
        $amount = (int) $request->input('amount_cents');
        if (! hash_equals(self::sign($ref, $status, $amount), (string) $request->input('signature'))) {
            throw new InvalidCallback('Bad signature');
        }

        return new GatewayResult(
            ['paid' => GatewayResult::PAID, 'failed' => GatewayResult::FAILED, 'cancelled' => GatewayResult::CANCELLED][$status] ?? GatewayResult::PENDING,
            $ref, $amount, 'MOCK-'.$ref, $status === 'paid' ? null : ($request->input('reason') ?: $status), $request->only(['reference', 'status', 'amount_cents', 'reason']),
        );
    }

    /** The mock bank remembers its outcome on the payment, so an inquiry returns what the "customer" did. */
    public function inquire(Payment $payment): GatewayResult
    {
        $o = $payment->provider_data['mock_outcome'] ?? null;

        return new GatewayResult($o ?: GatewayResult::PENDING, $payment->reference, $o === GatewayResult::PAID ? $payment->total_cents : null, 'MOCK-'.$payment->reference);
    }
}
