<?php

namespace App\Payments;

use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** What staff can do to a booking from the dashboard. Each action writes to the booking's activity log. */
class BookingActions
{
    /** A payment taken outside the website (cash or card in Kathmandu, bank transfer). Amount is the part that counts toward the trip price. */
    public static function recordOfflinePayment(Booking $b, int $amountCents, string $method, ?string $note = null, ?int $userId = null): Payment
    {
        if ($amountCents <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount above zero.']);
        }
        $due = max(0, $b->total_cents - $b->paid_cents);
        if ($amountCents > $due) {
            throw ValidationException::withMessages(['amount' => 'That is more than the balance due ('.BookingMailer::money($due).').']);
        }

        return DB::transaction(function () use ($b, $amountCents, $method, $note, $userId) {
            $b = Booking::lockForUpdate()->find($b->id);
            $p = $b->payments()->create([
                'reference' => BookingRefs::payment(), 'kind' => $b->paid_cents > 0 ? 'balance' : 'deposit', 'amount_cents' => $amountCents, 'fee_cents' => 0, 'total_cents' => $amountCents,
                'currency' => $b->currency, 'status' => 'captured', 'provider' => 'offline', 'payer_name' => $b->lead_name, 'payer_email' => $b->lead_email,
                'purpose' => $b->snapshot['trip'] ?? 'Booking payment', 'note' => trim($method.($note ? ': '.$note : '')), 'paid_at' => now(),
            ]);
            $b->paid_cents += $amountCents;
            $wasPending = $b->status === 'pending';
            if ($b->paid_cents >= $b->total_cents) {
                $b->status = 'balance_paid';
            } elseif ($wasPending && $b->paid_cents >= $b->deposit_cents) {
                $b->status = 'deposit_paid';
            }
            $b->save();
            if ($wasPending && $b->status !== 'pending') {
                $b->departure?->increment('seats_booked', $b->pax);
            }
            $b->events()->create(['user_id' => $userId, 'event' => 'offline_payment_recorded', 'data' => ['amount_cents' => $amountCents, 'method' => $method, 'payment' => $p->reference]]);

            return $p;
        });
    }

    public static function cancel(Booking $b, ?string $reason = null, ?int $userId = null): void
    {
        if (in_array($b->status, ['cancelled', 'refunded'], true)) {
            return;
        }
        DB::transaction(function () use ($b, $reason, $userId) {
            if (in_array($b->status, ['deposit_paid', 'balance_paid'], true)) {
                $b->departure?->decrement('seats_booked', min($b->pax, (int) $b->departure->seats_booked));
            }
            $b->update(['status' => 'cancelled']);
            $b->events()->create(['user_id' => $userId, 'event' => 'cancelled', 'data' => ['reason' => $reason]]);
        });
    }

    /** Record that the refund was made in the HBL portal. Nothing is sent to the bank from here. */
    public static function markRefunded(Booking $b, ?string $note = null, ?int $userId = null): void
    {
        DB::transaction(function () use ($b, $note, $userId) {
            if (in_array($b->status, ['deposit_paid', 'balance_paid'], true)) {
                $b->departure?->decrement('seats_booked', min($b->pax, (int) $b->departure->seats_booked));
            }
            $b->payments()->where('status', 'captured')->update(['status' => 'refunded']);
            $b->update(['status' => 'refunded']);
            $b->events()->create(['user_id' => $userId, 'event' => 'marked_refunded', 'data' => ['note' => $note]]);
        });
    }

    public static function addNote(Booking $b, string $note, ?int $userId = null): void
    {
        $b->events()->create(['user_id' => $userId, 'event' => 'note', 'data' => ['note' => $note]]);
    }
}
