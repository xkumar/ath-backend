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
            ->where('created_at', '<=', now()->subMinutes(config('payments.inquire_after_minutes')))
            ->where('inquiry_attempts', '<', config('payments.inquire_max_attempts'))->get();

        foreach ($due as $p) {
            $p->increment('inquiry_attempts');
            $p->update(['last_inquiry_at' => now()]);
            try {
                $processor->apply($gateway->inquire($p), 'inquiry');
            } catch (\Throwable $e) {
                report($e);
            }
        }
        $this->info("Checked {$due->count()} payment(s).");

        return self::SUCCESS;
    }
}
