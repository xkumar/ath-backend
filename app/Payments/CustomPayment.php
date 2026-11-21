<?php

namespace App\Payments;

use App\Models\Payment;
use App\Models\Setting;
use App\Models\Trip;
use Illuminate\Validation\ValidationException;

/** The public /pay/ page: a payment of any amount that belongs to no booking, for a trip or for something else. The 4% bank fee is added on top, as at checkout. */
class CustomPayment
{
    public function __construct(private Gateway $gateway) {}

    public static function minUsd(): float
    {
        return (float) (Setting::where('key', 'pay_min_usd')->first()?->value ?: 10);
    }

    public static function maxUsd(): float
    {
        return (float) (Setting::where('key', 'pay_max_usd')->first()?->value ?: 20000);
    }

    /** The trips someone can say they are paying for: every published trip, by name. @return list<array{id:int,title:string}> */
    public static function trips(): array
    {
        return Trip::published()->orderBy('title')->get(['id', 'title'])->map(fn ($t) => ['id' => $t->id, 'title' => $t->title])->all();
    }

    /** @param array{name:string,email:string,amount:numeric,paying_for:string,other_text:?string,remarks:?string} $d */
    public function start(array $d): array
    {
        $trip = $d['paying_for'] === 'other' ? null : Trip::published()->find((int) $d['paying_for']);
        if ($d['paying_for'] !== 'other' && ! $trip) {
            throw ValidationException::withMessages(['paying_for' => 'Please choose a trip from the list, or "Other".']);
        }
        $amountCents = (int) round(((float) $d['amount']) * 100);
        $feeCents = (int) round($amountCents * Pricing::feePercent() / 100);

        $payment = Payment::create([
            'reference' => BookingRefs::payment(), 'kind' => 'pay_page', 'amount_cents' => $amountCents, 'fee_cents' => $feeCents, 'total_cents' => $amountCents + $feeCents,
            'currency' => 'USD', 'status' => 'initiated', 'provider' => $this->gateway->name(),
            'payer_name' => $d['name'], 'payer_email' => $d['email'],
            'purpose' => $trip ? $trip->title : 'Other: '.trim((string) $d['other_text']),
            'note' => filled($d['remarks'] ?? null) ? trim($d['remarks']) : null,
        ]);

        try {
            $page = $this->gateway->start($payment, $trip?->title ?? 'Payment to Ace the Himalaya');
            $payment->logs()->create(['direction' => 'request', 'payload' => ['order' => $payment->reference, 'amount_cents' => $payment->total_cents, 'currency' => 'USD']]);
            $payment->logs()->create(['direction' => 'response', 'http_status' => 200, 'payload' => ['url' => $page['url'], 'ref' => $page['ref']]]);
            $payment->update(['payment_url' => $page['url'], 'provider_ref' => $page['ref']]);
        } catch (\Throwable $e) {
            report($e);
            $payment->logs()->create(['direction' => 'response', 'http_status' => 500, 'payload' => ['error' => mb_substr($e->getMessage(), 0, 300)]]);
            $payment->update(['status' => 'failed', 'failure_reason' => 'Could not reach the bank']);
            throw ValidationException::withMessages(['payment' => 'We could not start the payment. Please try again in a moment.']);
        }

        return ['payment' => $payment, 'url' => $page['url']];
    }
}
