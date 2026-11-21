<?php

namespace App\Payments;

use App\Models\Payment;
use Illuminate\Http\Request;

interface Gateway
{
    public function name(): string;

    /** Ask the bank for a hosted payment page. @return array{url: string, ref: ?string} */
    public function start(Payment $payment, string $productName): array;

    /** Verify and decode the bank's server-to-server callback. Throws InvalidCallback when it cannot be trusted. */
    public function parseCallback(Request $request): GatewayResult;

    /** Ask the bank what happened to a payment (used for payments whose callback never arrived). */
    public function inquire(Payment $payment): GatewayResult;
}
