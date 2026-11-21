<?php

namespace App\Jobs;

use App\Models\EmailLog;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;

/** Sends the stored email and records the result. Used for the first send and for "Resend" in the admin. */
class SendEmailLog
{
    use Dispatchable;

    /** @param bool $force true for "Resend": send even if it was sent before */
    public function __construct(public int $logId, public bool $force = false) {}

    public function handle(): void
    {
        $log = EmailLog::find($this->logId);
        // The first send only handles a still-queued email, so a repeated after-response run can never deliver it twice.
        if (! $log || (! $this->force && $log->status !== 'queued')) {
            return;
        }
        $log->increment('attempts');

        try {
            $sent = Mail::html($log->body_html, function (Message $m) use ($log) {
                $m->to($log->to_email)->subject($log->subject);
                if ($log->reply_to) {
                    $m->replyTo($log->reply_to);
                }
                // The logo is attached to the email itself. Its web address (the site's own address) cannot be reached from a
                // reader's inbox while the site runs on this computer, and many mail apps hide linked pictures anyway.
                $logo = public_path('images/email-logo.png');
                $pattern = '#src="[^"]*images/email-logo\.png"#';
                if (is_file($logo) && preg_match($pattern, $log->body_html)) {
                    $m->html(preg_replace($pattern, 'src="'.$m->embedData(file_get_contents($logo), 'ace-logo.png', 'image/png').'"', $log->body_html));
                }
            });
            $log->update([
                'status' => 'sent', 'error' => null, 'sent_at' => now(),
                'mailer' => config('mail.default'), 'message_id' => $sent?->getMessageId(),
            ]);
        } catch (\Throwable $e) {
            report($e);
            $log->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000), 'mailer' => config('mail.default')]);
        }
    }
}
