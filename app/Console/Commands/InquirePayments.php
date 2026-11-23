<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Payments\Gateway;
use App\Payments\PaymentProcessor;
use Illuminate\Console\Command;

class InquirePayments extends Command
{
    protected $signature = 'payments:inquire';

    protected $description = 'Ask the bank about payments whose callback never arrived';

    public function handle(Gateway $gateway, PaymentProcessor $processor): int
    {
        $due = Payment::where('status', 'initiated')->where('provider', $gateway->name())
            ->where('created_at', '<=', now()->subMinutes((int) config('payments.inquire_after_minutes')))->get();

        $closed = 0;
        foreach ($due as $p) {
            $p->increment('inquiry_attempts');
            $p->update(['last_inquiry_at' => now()]);
            $result = null;
            try {
                $result = $gateway->inquire($p);
                $processor->apply($result, 'inquiry');
            } catch (\Throwable $e) {
                report($e);
            }
            // Too old and the bank has said it is not paid: the customer left. We only close when the bank really answered, and only when its
            // word means "not paid yet" (nothing, or HBL's PCPS / I / P). A word we do not know could be a charged payment: staff are told instead.
            if ($result && $p->fresh()->status === 'initiated' && $p->created_at->lte(now()->subMinutes((int) config('payments.inquire_until_minutes')))) {
                if ($result->code === null || in_array(mb_strtolower($result->code), ['pcps', 'i', 'p'], true)) {
                    $closed += (int) $processor->abandon($p);
                } elseif (! $p->needs_review) {
                    $p->update(['needs_review' => true, 'note' => trim(($p->note ? $p->note."\n" : '').'HBL answered with a status we do not know ("'.$result->code.'"): check this payment in the HBL dashboard before closing it.')]);
                }
            }
        }
        $this->info("Checked {$due->count()} payment(s), closed {$closed} that were never completed.");

        return self::SUCCESS;
    }
}
