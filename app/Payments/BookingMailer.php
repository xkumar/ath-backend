<?php

namespace App\Payments;

use App\Forms\MergeTags;
use App\Jobs\SendEmailLog;
use App\Models\Booking;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\Payment;

/** Booking and payment emails. Every email is written to the email log first, then sent, like the form emails. */
class BookingMailer
{
    public static function money(int $cents): string
    {
        return BookingMerge::money($cents);
    }

    /** The person who pays: the booking's lead traveler, or the payer of a /pay/ payment. */
    private static function payerEmail(Payment $p): string
    {
        return (string) ($p->booking ? $p->booking->lead_email : $p->payer_email);
    }

    /** @return list<string> */
    private static function recipients(EmailTemplate $t, Payment $p): array
    {
        $to = strtr($t->to, ['{email}' => self::payerEmail($p), '{admin_email}' => MergeTags::adminEmail()]);

        return collect(preg_split('/[\s,;]+/', $to, -1, PREG_SPLIT_NO_EMPTY))->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->unique()->values()->all();
    }

    /** @return array{0:string,1:string} subject and finished HTML */
    public static function build(EmailTemplate $t, Payment $p): array
    {
        $subject = BookingMerge::render($t->subject, $p);

        $url = rtrim(config('app.frontend_url'), '/');

        // the same layout as the form emails: logo, REF ID chips, the text and its details, head office and team
        return [$subject, view('emails.booking-notification', [
            'subject' => $subject,
            'body' => BookingMerge::render($t->body, $p, html: true),
            'kind' => str_starts_with($t->key, 'staff_') ? 'admin' : 'confirmation',
            'ref' => (string) $p->booking?->reference,
            'payRef' => $p->reference,
            'when' => ($p->paid_at ?? $p->created_at ?? now())->copy()->timezone(\App\Support\Dates::timezone())->format('j M Y, H:i').' (NPT)',
            'footer' => \App\Support\EmailFooter::data(),
            'contactEmail' => (string) (\App\Models\Setting::where('key', 'email')->value('value') ?: 'info@acethehimalaya.com'),   // the address shown to travellers
            'siteUrl' => $url,
            'siteHost' => preg_replace('#^https?://#', '', $url),
        ])->render()];
    }

    private static function send(string $key, Payment $p, ?string $onlyTo = null): void
    {
        $t = EmailTemplate::forKey($key);
        $b = $p->booking;
        if (! $onlyTo && ! $t->is_active) {
            return;
        }
        [$subject, $html] = self::build($t, $p);
        $reply = trim(strtr((string) $t->reply_to, ['{email}' => self::payerEmail($p), '{admin_email}' => MergeTags::adminEmail()]));
        // the owner of the log row: the booking, or the payment itself when there is no booking
        $owner = $b ? ['booking_id' => $b->id] : ['payment_id' => $p->id];
        foreach ($onlyTo ? [$onlyTo] : self::recipients($t, $p) as $to) {
            // one email of each kind per booking (or payment) and recipient: a repeated callback must never send it twice
            if (! $onlyTo && ! in_array($key, ['payment_failed', 'staff_payment_failed'], true) && EmailLog::where($owner)->where('kind', $key)->where('to_email', $to)->where('status', '!=', 'failed')->exists()) {
                continue;
            }
            $log = EmailLog::create($owner + [
                'kind' => $onlyTo ? 'test' : $key, 'to_email' => $to, 'reply_to' => filter_var($reply, FILTER_VALIDATE_EMAIL) ?: null,
                'subject' => ($onlyTo ? '[Test] ' : '').$subject, 'body_html' => $html, 'status' => 'queued',
            ]);
            SendEmailLog::dispatchAfterResponse($log->id);
        }
    }

    public static function paid(Payment $p): void
    {
        if (! $p->booking) {
            if ($p->kind === 'pay_page') {
                self::send('pay_receipt', $p);        // the payer's receipt
                self::send('staff_pay_paid', $p);     // the team's note
            }

            return;
        }
        self::send('booking_paid', $p);
        self::send('staff_booking_paid', $p);
    }

    public static function failed(Payment $p): void
    {
        if (! $p->booking && $p->kind === 'pay_page' && $p->status === 'failed') {
            self::send('staff_pay_failed', $p);   // the payer is not emailed; only the team hears of it

            return;
        }
        if ($p->booking && $p->status === 'failed') {
            self::send('payment_failed', $p);         // to the traveler: we have your details, we will contact you
            self::send('staff_payment_failed', $p);   // to the team: someone has to call them
        }
    }

    /** Sends one template to a single address, using a real payment, so an editor can see the result in a real inbox. */
    public static function sendTest(EmailTemplate $t, Payment $p, string $to): void
    {
        self::send($t->key, $p, $to);
    }
}
