<?php

namespace App\Payments;

use App\Models\Payment;
use Illuminate\Http\Request;

/**
 * Himalayan Bank (2C2P PACO) adapter. Not wired up yet: it needs the UAT credentials and the callback format from HBL.
 * The request shape (JWS PS256 signed, JWE RSA-OAEP / A128CBC-HS256 encrypted, POST api/1.0/Payment/prePaymentUi) is
 * documented in docs/requirements-v1.0.md section 7.6; the reference code is github.com/bickyraj/hbl.
 */
class HblGateway implements Gateway
{
    public function name(): string
    {
        return 'hbl';
    }

    private function notReady(): never
    {
        throw new \LogicException('The HBL gateway is not set up yet. Use PAYMENT_GATEWAY=mock until the HBL credentials arrive.');
    }

    public function start(Payment $payment, string $productName): array
    {
        $this->notReady();
    }

    public function parseCallback(Request $request): GatewayResult
    {
        $this->notReady();
    }

    public function inquire(Payment $payment): GatewayResult
    {
        $this->notReady();
    }
}
