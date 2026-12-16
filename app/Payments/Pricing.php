<?php

namespace App\Payments;

use App\Models\Addon;
use App\Models\Booking;
use App\Models\Departure;
use App\Models\PriceTier;
use App\Models\PromoCode;
use App\Models\Setting;
use Illuminate\Validation\ValidationException;

/** The one place that works out what a booking costs. The browser never decides a price. */
class Pricing
{
    public static function feePercent(): float
    {
        return (float) (Setting::where('key', 'processing_fee_percent')->first()?->value ?? 3.5);
    }

    /** @param array<int, int> $addonQty addon id => quantity */
    public static function quote(Departure $departure, int $pax, array $addonQty = [], ?string $promo = null, ?string $email = null): Quote
    {
        $trip = $departure->trip;
        if ($pax < ($min = $trip->minParticipants($departure))) {
            throw ValidationException::withMessages(['pax' => "This trip needs at least {$min} travelers."]);
        }
        $private = $departure->kind === 'private' ? $trip->privatePricing() : null;
        $unit = $departure->price_override_cents ?: ($private ? self::privatePrice($private['tiers'], $pax) : ($trip->group_pricing ? self::tierPrice($departure, $pax) : self::singlePrice($trip)));

        $base = $unit * $pax;
        $lines = [];
        $addonTotal = 0;
        $allowed = $trip->addons()->where('addons.is_active', true)->get()->keyBy('id');
        foreach ($addonQty as $id => $qty) {
            $qty = (int) $qty;
            if ($qty <= 0) {
                continue;
            }
            $a = $allowed[$id] ?? throw ValidationException::withMessages(['addons' => 'One of the extras is not available for this trip.']);
            if ($a->max_qty && $qty > $a->max_qty) {
                throw ValidationException::withMessages(['addons' => "Too many of \"{$a->name}\"."]);
            }
            $amount = $a->price_cents * $qty; // an add-on costs its price times the quantity chosen, whatever the number of travelers
            $lines[] = ['addon_id' => $a->id, 'name' => $a->name, 'qty' => $qty, 'unit_price_cents' => $a->price_cents, 'amount_cents' => $amount];
            $addonTotal += $amount;
        }

        $discount = 0;
        $code = null;
        $rule = null;
        if ($promo !== null && trim($promo) !== '') {
            $p = self::promo($promo, $trip->id, $pax, $base + $addonTotal, $email);
            // an offer code takes its amount off each traveller's price (as the offer shows it); other fixed codes are one amount off the booking
            $discount = min($base, $p->type === 'percent' ? (int) round($base * $p->value / 100) : (int) $p->value * 100 * ($p->season_offer_id ? $pax : 1));
            $code = $p->code;
            $rule = ['code' => $p->code, 'type' => $p->type, 'value' => (int) $p->value, 'per_person' => (bool) $p->season_offer_id];
        }

        $total = $base + $addonTotal - $discount;
        $pct = $trip->depositPercent();
        $deposit = (int) round($total * $pct / 100);
        $fee = self::feePercent();
        $feeCents = (int) round($deposit * $fee / 100);

        return new Quote($unit, $base, $lines, $addonTotal, $discount, $code, $total, $deposit, $fee, $feeCents, $deposit + $feeCents, $pct, $rule);
    }

    /** @param list<array{min_pax: int, max_pax: ?int, price_cents: int}> $tiers */
    private static function privatePrice(array $tiers, int $pax): int
    {
        foreach ($tiers as $t) {
            if ($pax >= $t['min_pax'] && ($t['max_pax'] === null || $pax <= $t['max_pax'])) {
                return $t['price_cents'];
            }
        }
        throw ValidationException::withMessages(['pax' => 'No price is set for this group size.']);
    }

    private static function singlePrice(\App\Models\Trip $trip): int
    {
        return $trip->singlePriceCents() ?? throw ValidationException::withMessages(['pax' => 'No price is set for this trip.']);
    }

    private static function tierPrice(Departure $d, int $pax): int
    {
        $tiers = PriceTier::where('trip_id', $d->trip_id)->where(fn ($q) => $q->where('departure_id', $d->id)->orWhereNull('departure_id'))->get();
        // a departure's own tiers win over the trip's defaults
        $own = $tiers->where('departure_id', $d->id);
        $pool = $own->isNotEmpty() ? $own : $tiers->whereNull('departure_id');
        $tier = $pool->first(fn ($t) => $pax >= $t->min_pax && ($t->max_pax === null || $pax <= $t->max_pax));
        if (! $tier) {
            throw ValidationException::withMessages(['pax' => 'No price is set for this group size.']);
        }

        return (int) $tier->price_cents;
    }

    private static function promo(string $code, int $tripId, int $pax, int $spend, ?string $email): PromoCode
    {
        $bad = fn (string $m) => ValidationException::withMessages(['promo_code' => $m]);
        $p = PromoCode::matching($code, $tripId)->first();
        if (! $p) {
            throw $bad(PromoCode::where('is_active', true)->whereRaw('LOWER(code) = ?', [mb_strtolower(trim($code))])->exists() ? 'That code does not apply to this trip.' : 'We do not recognise that code.');
        }
        if (($p->starts_at && $p->starts_at->isFuture()) || ($p->ends_at && $p->ends_at->isPast())) {
            throw $bad('That code is not valid right now.');
        }
        if ($p->season_offer_id) {   // a code made inside an offer works while that offer runs (matching() already limited it to the offer's trips)
            $o = $p->seasonOffer;
            if (! $o || ! $o->is_active || $o->starts_at->isFuture() || $o->ends_at->isPast()) {
                throw $bad('That code is not valid right now.');
            }
        }
        if ($p->max_uses && $p->used_count >= $p->max_uses) {
            throw $bad('That code has been fully used.');
        }
        if ($p->min_pax && $pax < $p->min_pax) {
            throw $bad("That code needs at least {$p->min_pax} travelers.");
        }
        if ($p->min_spend_cents && $spend < $p->min_spend_cents) {
            throw $bad('Your booking is below the minimum for that code.');
        }
        if ($p->max_uses_per_customer && $email && Booking::where('promo_code', $p->code)->where('trip_id', $tripId)->where('lead_email', $email)->whereIn('status', ['deposit_paid', 'balance_paid'])->count() >= $p->max_uses_per_customer) {
            throw $bad('You have already used that code.');
        }

        return $p;
    }
}
