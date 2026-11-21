<?php

namespace App\Forms;

use App\Jobs\SendEmailLog;
use App\Models\EmailLog;
use App\Models\FormNotification;
use App\Models\FormSubmission;

/** Turns a form's notifications into email log rows and sends them (the log row is the record of what went out). */
class FormMailer
{
    public static function sendFor(FormSubmission $s): void
    {
        $s->loadMissing('form.notifications');
        foreach ($s->form->notifications->where('is_active', true) as $n) {
            foreach (self::recipients($n, $s) as $to) {
                self::queue($n, $s, $to);
            }
        }
    }

    /** @return list<string> */
    public static function recipients(FormNotification $n, FormSubmission $s): array
    {
        $to = strtr($n->to, ['{email}' => (string) $s->email, '{admin_email}' => MergeTags::adminEmail()]);
        $list = collect(preg_split('/[\s,;]+/', $to, -1, PREG_SPLIT_NO_EMPTY))->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->unique();

        return $list->values()->all();
    }

    /** The finished email: the notification's text, then the layout (logo, REF ID, details, footer). */
    public static function html(FormNotification $n, FormSubmission $s): string
    {
        $url = rtrim(config('app.frontend_url'), '/');

        return view('emails.form-notification', [
            'subject' => MergeTags::render($n->subject, $s),
            'body' => MergeTags::render($n->message, $s, html: true),
            'kind' => $n->type === 'admin' ? 'admin' : 'confirmation',
            'ref' => 'ATH-'.$s->id,
            'ip' => $s->ip,
            'when' => ($s->created_at ?? now())->copy()->timezone(\App\Support\Dates::timezone())->format('j M Y, H:i').' (NPT)',
            // a message that places {all_fields} itself keeps its own table
            'rows' => str_contains($n->message, '{all_fields}') ? [] : self::rows($s),
            'footer' => \App\Support\EmailFooter::data(),
            'contactEmail' => (string) (\App\Models\Setting::where('key', 'email')->value('value') ?: 'info@acethehimalaya.com'),   // the address shown to travellers (not the staff inbox)
            'siteUrl' => $url,
            'siteHost' => preg_replace('#^https?://#', '', $url),
        ])->render();
    }

    /** @return list<array{label: string, html: string}> the answers, the trip first; empty answers and page addresses are left out */
    public static function rows(FormSubmission $s): array
    {
        $fields = collect($s->fields ?? [])
            ->reject(fn ($f) => trim((string) ($f['display'] ?? '')) === '')
            ->reject(fn ($f) => $f['type'] === 'hidden' && preg_match('#^https?://#i', (string) $f['display']));
        $trip = $fields->filter(fn ($f) => $f['type'] === 'hidden');

        return $trip->concat($fields->reject(fn ($f) => $f['type'] === 'hidden'))->map(fn ($f) => [
            'label' => $f['label'],
            'html' => $f['type'] === 'email' ? '<a href="mailto:'.e($f['display']).'" style="color:#141414">'.e($f['display']).'</a>' : nl2br(e($f['display'])),
        ])->values()->all();
    }

    public static function queue(FormNotification $n, FormSubmission $s, string $to): EmailLog
    {
        $replyTo = $n->reply_to ? trim(strtr($n->reply_to, ['{email}' => (string) $s->email, '{admin_email}' => MergeTags::adminEmail()])) : null;
        $log = EmailLog::create([
            'form_submission_id' => $s->id,
            'form_notification_id' => $n->id,
            'to_email' => $to,
            'reply_to' => filter_var($replyTo, FILTER_VALIDATE_EMAIL) ? $replyTo : null,
            'subject' => MergeTags::render($n->subject, $s),
            'body_html' => self::html($n, $s),
            'status' => 'queued',
        ]);
        SendEmailLog::dispatchAfterResponse($log->id);

        return $log;
    }
}
