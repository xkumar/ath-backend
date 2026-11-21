<?php

namespace App\Payments;

/** A server-side price for a booking. All money is in cents. */
final class Quote
{
    public function __construct(
        public int $unitCents, public int $baseCents, public array $addonLines, public int $addonCents,
        public int $discountCents, public ?string $promoCode, public int $totalCents, public int $depositCents,
        public float $feePercent, public int $feeCents, public int $payNowCents, public float $depositPercent, public ?array $promo = null,
    ) {}

    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
