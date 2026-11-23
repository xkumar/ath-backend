<?php

namespace App\Payments;

use App\Models\Payment;
use App\Models\PromoCode;
use Illuminate\Support\Facades\DB;

/**
 * Applies what the bank reported to a payment. Safe to call many times for the same payment:
 * a callback that arrives twice, or a callback plus an inquiry, only ever changes the books once.
 */
class PaymentProcessor
{
    /** @return bool true when this call changed the payment */
    public function apply(GatewayResult $r, string $via = 'callback'): bool
    {
        $changed = false;
        $paidNow = false;

        DB::transaction(function () use ($r, $via, &$changed, &$paidNow) {
            $p = Payment::where('reference', $r->reference)->lockForUpdate()->first();
            if (! $p) {
                return;
            }
            $p->logs()->create(['direction' => $via === 'callback' ? 'callback' : 'response', 'http_status' => 200, 'payload' => ['status' => $r->status, 'amount_cents' => $r->amountCents, 'ref' => $r->providerRef, 'reason' => $r->reason]]);
            if ($via === 'callback') {
                $p->callback_at = now();
            }

            // a payment that is already settled never goes backwards
            if (in_array($p->status, ['captured', 'refunded'], true)) {
                $p->save();

                return;
            }

            if ($r->status === GatewayResult::PAID) {
                if ($r->amountCents !== null && $r->amountCents !== (int) $p->total_cents) {
                    // the bank charged a different amount than we asked for: keep the money record honest and flag it for staff
                    $p->needs_review = true;
                    $p->note = trim(($p->note ? $p->note."\n" : '')."Bank reported {$r->amountCents} cents, we expected {$p->total_cents}.");
                }
                $p->fill(['status' => 'captured', 'paid_at' => now(), 'provider_ref' => $r->providerRef ?: $p->provider_ref, 'failure_reason' => null])->save();
                $b = $p->booking;
                if ($b) {
                    $b->increment('paid_cents', $p->amount_cents);
                    $b->refresh();
                    if ($b->status === 'pending') {
                        $b->update(['status' => 'deposit_paid']);
                        $b->departure?->increment('seats_booked', $b->pax);
                        if ($b->promo_code) {
                            PromoCode::matching($b->promo_code, (int) $b->trip_id)->first()?->increment('used_count');
                        }
                    }
                    $b->events()->create(['event' => 'payment_captured', 'data' => ['payment' => $p->reference, 'via' => $via, 'amount_cents' => $p->total_cents]]);
                }
                $changed = $paidNow = true;
            } elseif (in_array($r->status, [GatewayResult::FAILED, GatewayResult::CANCELLED], true)) {
                $p->fill(['status' => 'failed', 'failure_reason' => $r->status === GatewayResult::CANCELLED ? 'Cancelled by the customer' : ($r->reason ?: 'Declined by the bank')])->save();
                $p->booking?->events()->create(['event' => 'payment_failed', 'data' => ['payment' => $p->reference, 'reason' => $p->failure_reason]]);
                $changed = true;
            } else {
                $p->save();
            }
        });

        if ($changed) {
            $p = Payment::where('reference', $r->reference)->first();
            $paidNow ? BookingMailer::paid($p) : BookingMailer::failed($p);
        }

        return $changed;
    }

    /**
     * Closes a payment the customer never completed (the bank was asked and has not said it is paid). No email: the customer simply left.
     * Safe when a callback arrives at the same time: a payment that is no longer "initiated" is left alone.
     *
     * @return bool true when the payment was closed
     */
    public function abandon(Payment $payment): bool
    {
        return DB::transaction(function () use ($payment) {
            $p = Payment::whereKey($payment->id)->lockForUpdate()->first();
            if (! $p || $p->status !== 'initiated') {
                return false;
            }
            $p->update(['status' => 'failed', 'failure_reason' => 'Payment not completed']);
            $p->logs()->create(['direction' => 'response', 'http_status' => 200, 'payload' => ['closed' => 'not completed within '.config('payments.inquire_until_minutes').' minutes']]);
            $p->booking?->events()->create(['event' => 'payment_failed', 'data' => ['payment' => $p->reference, 'reason' => 'Payment not completed']]);

            return true;
        });
    }
}
