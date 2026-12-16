<?php

namespace App\Payments;

use App\Models\Booking;
use App\Models\Departure;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Creates a pending booking with its travelers, add-ons and a deposit payment, then asks the bank for the payment page. */
class CheckoutService
{
    public function __construct(private Gateway $gateway) {}

    /** @return array{booking: Booking, payment: Payment, url: string} */
    public function start(array $d, ?string $ip = null): array
    {
        $departure = Departure::with('trip.destination')->findOrFail($d['departure_id']);
        $trip = $departure->trip;

        if ($trip->providerFor($departure) !== 'hbl') {
            throw ValidationException::withMessages(['departure_id' => 'This departure is not booked through our own checkout.']);
        }
        $private = $departure->kind === 'private';
        if ($private && ! $trip->private_show_dates) {
            throw ValidationException::withMessages(['departure_id' => 'This private trip date can no longer be booked.']);
        }
        if ($departure->status === 'sold_out' || $departure->start_date->lt(\App\Support\Dates::now()->addDays($trip->bookingDeadlineDays($departure->kind))->toDateString()) || ($departure->hasSeatLimit() && $departure->seatsLeft() < $d['pax'])) {
            throw ValidationException::withMessages(['departure_id' => 'This departure no longer has room for that many travelers.']);
        }

        $lead = $d['travelers'][0];
        $quote = Pricing::quote($departure, (int) $d['pax'], collect($d['addons'] ?? [])->pluck('qty', 'id')->all(), $d['promo_code'] ?? null, $lead['email']);

        [$booking, $payment] = DB::transaction(function () use ($d, $departure, $trip, $lead, $quote, $ip, $private) {
            $booking = Booking::create([
                'reference' => BookingRefs::booking(), 'trip_id' => $trip->id, 'departure_id' => $departure->id, 'provider' => 'hbl', 'status' => 'pending',
                'pax' => $d['pax'], 'lead_name' => $lead['name'], 'lead_email' => $lead['email'], 'lead_phone' => $lead['phone'], 'lead_country' => $lead['nationality'],
                'source' => $d['source'] ?? null, 'notes' => $d['notes'] ?? null, 'currency' => 'USD',
                'total_cents' => $quote->totalCents, 'deposit_cents' => $quote->depositCents, 'promo_code' => $quote->promoCode, 'discount_cents' => $quote->discountCents,
                'terms_accepted_at' => now(), 'terms_accepted_ip' => $ip,
                'snapshot' => [
                    'trip' => $trip->title, 'trip_slug' => $trip->slug, 'start' => $departure->start_date->toDateString(), 'end' => $departure->end_date->toDateString(),
                    'unit_cents' => $quote->unitCents, 'deposit_percent' => $quote->depositPercent, 'fee_percent' => $quote->feePercent, 'addons' => $quote->addonLines,
                ] + ($private ? ['private' => true] : []),
            ]);
            foreach ($d['travelers'] as $i => $t) {
                $booking->travelers()->create([
                    'name' => $t['name'], 'email' => $t['email'], 'is_lead' => $i === 0, 'gender' => $t['gender'], 'date_of_birth' => $t['date_of_birth'],
                    'phone' => $t['phone'], 'nationality' => $t['nationality'], 'passport_number' => $t['passport_number'],
                ]);
            }
            foreach ($quote->addonLines as $l) {
                $booking->addons()->create(['addon_id' => $l['addon_id'], 'name' => $l['name'], 'qty' => $l['qty'], 'unit_price_cents' => $l['unit_price_cents']]);
            }
            $payment = $booking->payments()->create([
                'reference' => BookingRefs::payment(), 'kind' => 'deposit', 'amount_cents' => $quote->depositCents, 'fee_cents' => $quote->feeCents,
                'total_cents' => $quote->payNowCents, 'currency' => 'USD', 'status' => 'initiated', 'provider' => $this->gateway->name(),
                'payer_name' => $lead['name'], 'payer_email' => $lead['email'], 'payer_phone' => $lead['phone'], 'payer_country' => $lead['nationality'],
                'purpose' => $trip->title.($private ? ' private trip' : '').' deposit',
            ]);
            $booking->events()->create(['event' => 'booking_created', 'data' => ['pax' => $d['pax'], 'payment' => $payment->reference]]);

            return [$booking, $payment];
        });

        try {
            $page = $this->gateway->start($payment, $trip->title);
            $payment->logs()->create(['direction' => 'request', 'payload' => ['order' => $payment->reference, 'amount_cents' => $payment->total_cents, 'currency' => 'USD']]);
            $payment->logs()->create(['direction' => 'response', 'http_status' => 200, 'payload' => ['url' => $page['url'], 'ref' => $page['ref']]]);
            $payment->update(['payment_url' => $page['url'], 'provider_ref' => $page['ref']]);
        } catch (\Throwable $e) {
            report($e);
            $payment->logs()->create(['direction' => 'response', 'http_status' => 500, 'payload' => ['error' => mb_substr($e->getMessage(), 0, 300)]]);
            $payment->update(['status' => 'failed', 'failure_reason' => 'Could not reach the bank']);
            throw ValidationException::withMessages(['payment' => 'We could not start the payment. Please try again in a moment.']);
        }

        return ['booking' => $booking, 'payment' => $payment, 'url' => $page['url']];
    }
}
