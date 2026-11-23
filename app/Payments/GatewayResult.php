<?php

namespace App\Payments;

/** What the bank told us about one payment, in our own terms. */
final class GatewayResult
{
    public const PAID = 'paid';
    public const FAILED = 'failed';
    public const CANCELLED = 'cancelled';
    public const PENDING = 'pending';

    public function __construct(
        public string $status,
        public string $reference,          // our payment reference
        public ?int $amountCents = null,    // what the bank says it charged (fee included)
        public ?string $providerRef = null, // the bank's own invoice / transaction number
        public ?string $reason = null,
        public array $raw = [],
        public ?string $code = null,        // the bank's own word for the state, when it gave one (HBL: "PCPS", "A"...)
    ) {}
}
