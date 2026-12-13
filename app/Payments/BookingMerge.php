<?php

namespace App\Payments;

use App\Forms\MergeTags;
use App\Models\Payment;
use App\Support\Options;
use Carbon\Carbon;

/** Fills the merge tags of a booking email. Single values are escaped; whole-section tags are ready-made HTML tables. */
class BookingMerge
{
    private const LABEL = 'font-size:13px;line-height:18px;color:#7a7a72;font-weight:600';
    private const VALUE = 'font-size:16px;line-height:24px;color:#141414;margin-top:2px;word-break:break-word';
    private const TD_K = 'padding:8px 12px;border-bottom:1px solid #e4e4e4;font-weight:600;vertical-align:top;width:36%';
    private const TD_V = 'padding:8px 12px;border-bottom:1px solid #e4e4e4;vertical-align:top';
    private const H_OLD = 'margin:24px 0 8px;font-size:15px;line-height:22px;color:#050505;text-transform:uppercase;letter-spacing:.04em';
    private const H = 'margin:28px 0 4px;padding:0 0 8px;border-bottom:2px solid #EFBF04;font-size:13px;line-height:18px;color:#141414;text-transform:uppercase;letter-spacing:.08em';
    private const BTN = 'display:inline-block;background:#efbf04;color:#141000;padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:600';

    public static function money(int $cents): string
    {
        return 'USD '.number_format($cents / 100, 2);
    }

    private static function date(?string $d): string
    {
        return $d ? Carbon::parse($d)->format('M j, Y') : '';   // a booking made by hand may have no dates
    }

    /** "X1234567" becomes "••••567" */
    public static function mask(?string $v): string
    {
        $v = (string) $v;

        return $v === '' ? '' : str_repeat('•', max(0, strlen($v) - 3)).substr($v, -3);
    }

    /** The details as the form emails show them: a small grey label over the value, two to a row, a thin line between rows. */
    private static function grid(array $rows): string
    {
        $rows = array_values(array_filter($rows, fn ($r) => $r[1] !== null && $r[1] !== ''));
        $cell = fn (array $r) => '<td width="50%" valign="top" style="padding:14px 12px 14px 0"><div style="'.self::LABEL.'">'.e($r[0]).'</div><div style="'.self::VALUE.'">'.nl2br(e((string) $r[1])).'</div></td>';
        $out = '';
        foreach (array_chunk($rows, 2) as $i => $pair) {
            $out .= '<tr style="border-bottom:1px solid #ececea">'.$cell($pair[0]).(isset($pair[1]) ? $cell($pair[1]) : '<td width="50%"></td>').'</tr>';
        }

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:0 0 8px">'.$out.'</table>';
    }

    /** The plain two-column list (name, value) used for extras, price and payment. */
    private static function table(array $rows): string
    {
        $out = '';
        foreach ($rows as [$k, $v]) {
            if ($v === null || $v === '') {
                continue;
            }
            // the name column takes the room that is left (it was a third of the width, so "Kathmandu Heritage Day Tour x 1" wrapped); the amount stays on one line
            $out .= '<tr><td style="'.str_replace('width:36%', 'width:auto', self::TD_K).'">'.e($k).'</td><td style="'.self::TD_V.';white-space:nowrap;text-align:right">'.nl2br(e((string) $v)).'</td></tr>';
        }

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:14px;line-height:20px;margin:0 0 8px">'.$out.'</table>';
    }

    /** `$plain`: the title without the gold line (extras, price, payment). */
    /** "Name x 2" with no-break spaces, so the " x 2" never drops to a line of its own. */
    private static function times(string $name, int|string $qty): string
    {
        return $name."\u{00A0}x\u{00A0}".$qty;
    }

    private static function section(string $title, string $html, bool $plain = false): string
    {
        return '<h3 style="'.($plain ? self::H_OLD : self::H).'">'.e($title).'</h3>'.$html;
    }

    /** @return array<string,string> tag => plain value */
    public static function values(Payment $p): array
    {
        if (! $p->booking) {
            return self::paymentValues($p);   // a payment of the /pay/ page: there is no booking, only the payer
        }
        $b = $p->booking->loadMissing('travelers', 'addons', 'departure');
        $s = $b->snapshot;
        $lead = $b->travelers->firstWhere('is_lead', true) ?? $b->travelers->first();
        $start = self::date($s['start'] ?? null);
        $end = self::date($s['end'] ?? null);

        return [
            '{booking_reference}' => $b->reference, '{payment_reference}' => $p->reference,
            '{lead_name}' => $b->lead_name, '{first_name}' => strtok($b->lead_name, ' ') ?: $b->lead_name, '{email}' => $b->lead_email, '{phone}' => (string) $b->lead_phone,
            '{nationality}' => (string) ($lead->nationality ?? $b->lead_country), '{trip}' => (string) ($s['trip'] ?? ''), '{dates}' => "$start to $end", '{start_date}' => $start, '{end_date}' => $end,
            '{pax}' => (string) $b->pax, '{total}' => self::money($b->total_cents), '{deposit}' => self::money($p->amount_cents), '{fee}' => self::money($p->fee_cents), '{paid}' => self::money($p->total_cents),
            '{balance}' => self::money(max(0, $b->total_cents - $b->paid_cents)), '{promo_code}' => (string) $b->promo_code, '{source}' => (string) $b->source, '{notes}' => (string) $b->notes,
            '{failure_reason}' => $p->failure_reason ? $p->failure_reason.'.' : '',
            '{purpose}' => (string) $p->purpose, '{amount}' => self::money($p->amount_cents), '{remarks}' => '',
            '{booking_url}' => url('/admin/bookings/'.$b->id), '{trip_url}' => rtrim(config('services.frontend.url'), '/').'/trip/'.($s['trip_slug'] ?? '').'/',
            '{admin_email}' => MergeTags::adminEmail(), '{site_name}' => (string) config('app.name'),
        ];
    }

    /** @return array<string,string> the same tags for a payment with no booking: the booking tags are empty, the payer's own are filled */
    private static function paymentValues(Payment $p): array
    {
        $name = trim((string) $p->payer_name);
        $empty = array_fill_keys(['{booking_reference}', '{phone}', '{dates}', '{start_date}', '{end_date}', '{pax}', '{total}', '{balance}', '{promo_code}', '{source}', '{notes}'], '');

        return $empty + [
            '{payment_reference}' => $p->reference, '{lead_name}' => $name, '{first_name}' => strtok($name, ' ') ?: $name, '{email}' => (string) $p->payer_email,
            '{nationality}' => (string) $p->payer_country, '{trip}' => (string) $p->purpose, '{purpose}' => (string) $p->purpose,
            '{deposit}' => self::money($p->amount_cents), '{amount}' => self::money($p->amount_cents), '{fee}' => self::money($p->fee_cents), '{paid}' => self::money($p->total_cents),
            '{failure_reason}' => $p->failure_reason ? $p->failure_reason.'.' : '', '{remarks}' => filled($p->note) ? 'Remarks from the payer: '.trim((string) $p->note) : '',
            '{booking_url}' => url('/admin/payments/'.$p->id), '{trip_url}' => rtrim((string) config('services.frontend.url'), '/').'/',
            '{admin_email}' => MergeTags::adminEmail(), '{site_name}' => (string) config('app.name'),
        ];
    }

    /** `$customer`: the traveler's copy, which has no booking reference (the sales team sends it later). */
    public static function bookingDetails(Payment $p, bool $customer = false): string
    {
        $b = $p->booking;
        $s = $b->snapshot;

        return self::grid([
            ...($customer ? [] : [['Booking reference', $b->reference]]), ['Status', Options::BOOKING_STATUS[$b->status] ?? $b->status], ['Trip', $s['trip'] ?? ''],
            ['Dates', self::date($s['start'] ?? null).' to '.self::date($s['end'] ?? null)], ['Travelers', $b->pax], ['Booked on', $b->created_at?->format('M j, Y H:i')],
            ['How they found us', $b->source], ['Notes from the traveler', $b->notes], ['Promo code', $b->promo_code],
        ]);
    }

    /** One card per traveler: number in a circle, name, a "Lead traveler" pill, then the details in two columns. */
    public static function travelers(Payment $p, bool $masked = false): string
    {
        $cell = fn (string $label, ?string $value) => '<td width="50%" valign="top" style="padding:0 8px 14px 0">'
            .'<div style="'.self::LABEL.'">'.e($label).'</div>'
            .'<div style="font-size:15px;line-height:22px;color:#141414;margin-top:2px;word-break:break-word">'.(($value ?? '') === '' ? '&mdash;' : nl2br(e($value))).'</div></td>';
        $out = '';
        $terms = rtrim((string) config('app.frontend_url'), '/').'/terms-and-conditions/';
        $accepted = $p->booking->terms_accepted_at !== null;   // the booking form needs the box ticked, once for the whole booking: every traveler's card shows it
        foreach ($p->booking->loadMissing('travelers')->travelers as $i => $t) {
            $pass = $masked ? self::mask($t->passport_number) : $t->passport_number;
            $pill = $t->is_lead ? '<span style="display:inline-block;margin-left:8px;padding:2px 8px;border-radius:12px;background:#dbeafe;color:#1e40af;font-size:12px;line-height:16px;font-weight:600">Lead traveler</span>' : '';
            $out .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 12px;border:1px solid #e4e4e4;border-radius:12px;background:#fafaf8"><tr><td style="padding:16px 16px 2px">'
                .'<table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 14px"><tr>'
                .'<td width="28" height="28" align="center" valign="middle" style="width:28px;height:28px;border-radius:14px;background:#27272a;color:#ffffff;font-size:14px;line-height:28px;font-weight:600">'.($i + 1).'</td>'
                .'<td style="padding-left:10px;font-size:16px;line-height:24px;font-weight:600;color:#050505">Traveler Information'.$pill.'</td></tr></table>'
                .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0">'
                .'<tr>'.$cell('Full name', $t->name).$cell('Email', $t->email).'</tr>'
                .'<tr>'.$cell('Gender', $t->gender).$cell('Date of birth', $t->date_of_birth).'</tr>'
                .'<tr>'.$cell('Phone number', $t->phone).$cell('Nationality', $t->nationality).'</tr>'
                .'<tr>'.$cell('Passport number', $pass).'<td width="50%"></td></tr>'
                .'<tr><td colspan="2" valign="top" style="padding:0 8px 14px 0">'
                .'<div style="'.self::LABEL.'">'.e("I agree to Ace the Himalaya's Terms and Conditions").'</div>'
                .'<div style="font-size:15px;line-height:22px;color:#141414;margin-top:2px;word-break:break-word"><a href="'.e($terms).'" style="color:#141414;text-decoration:underline">'.e($terms).'</a></div>'
                .'<div style="font-size:15px;line-height:22px;color:#141414;margin-top:2px">'.($accepted ? 'I agree to Terms and Conditions' : '&mdash;').'</div></td></tr>'
                .'</table></td></tr></table>';
        }

        return $out;
    }

    public static function addons(Payment $p): string
    {
        $lines = $p->booking->loadMissing('addons')->addons;
        if ($lines->isEmpty()) {
            return '<p style="margin:0 0 8px">No extras selected.</p>';
        }

        return self::table($lines->map(fn ($a) => [self::times($a->name, $a->qty), self::money($a->unit_price_cents).' each'])->all());
    }

    public static function priceBreakdown(Payment $p): string
    {
        $b = $p->booking;
        $s = $b->snapshot;
        $rows = [[$b->pax.' traveler'.($b->pax > 1 ? 's' : '')."\u{00A0}x\u{00A0}".str_replace(' ', "\u{00A0}", self::money((int) ($s['unit_cents'] ?? 0))), self::money((int) ($s['unit_cents'] ?? 0) * $b->pax)]];
        foreach ($s['addons'] ?? [] as $a) {
            $rows[] = [self::times($a['name'], (int) $a['qty']), self::money((int) $a['amount_cents'])];
        }
        if ($b->discount_cents > 0) {
            $rows[] = ['Discount'.($b->promo_code ? ' ('.$b->promo_code.')' : ''), '-'.self::money($b->discount_cents)];
        }
        $rows[] = ['Trip total', self::money($b->total_cents)];
        $rows[] = ['Deposit ('.rtrim(rtrim(number_format((float) ($s['deposit_percent'] ?? 0), 2), '0'), '.').'%)', self::money($p->amount_cents)];
        $rows[] = ['Card processing fee ('.rtrim(rtrim(number_format((float) ($s['fee_percent'] ?? 0), 2), '0'), '.').'%)', self::money($p->fee_cents)];
        $rows[] = [self::charged($p) ? 'Charged to the card' : 'Card total (not charged)', self::money($p->total_cents)];
        $rows[] = ['Balance still due', self::money(max(0, $b->total_cents - $b->paid_cents))];

        return self::table($rows);
    }

    /** Whether the money was really taken from the card (a refunded payment was taken too, then given back). */
    private static function charged(Payment $p): bool
    {
        return in_array($p->status, ['captured', 'refunded'], true);
    }

    public static function paymentDetails(Payment $p): string
    {
        return self::table([
            ['Payment reference', $p->reference], ['Bank reference', $p->provider_ref], ['Paid with', $p->provider === 'hbl' ? 'Card, via Himalayan Bank' : ucfirst($p->provider)],
            ['Status', Options::PAYMENT_STATUS[$p->status] ?? $p->status], [self::charged($p) ? 'Amount charged' : 'Amount attempted (not charged)', self::money($p->total_cents)], ['Paid on', $p->paid_at?->format('M j, Y H:i')],
            ['Reason it failed', $p->failure_reason],
        ]);
    }

    public static function all(Payment $p, bool $masked): string
    {
        return self::section('Booking', self::bookingDetails($p, $masked))
            .self::section('Travelers', self::travelers($p, $masked))
            .self::section('Extras', self::addons($p), true)
            .self::section('Price', self::priceBreakdown($p), true)
            .self::section('Payment', self::paymentDetails($p), true);
    }

    private static function button(string $label, string $href): string
    {
        return '<p style="margin:20px 0"><a href="'.e($href).'" style="'.self::BTN.'">'.e($label).'</a></p>';
    }

    /** Subject lines: plain text. Body: HTML. */
    public static function render(string $text, Payment $p, bool $html = false): string
    {
        $v = self::values($p);
        if (! $html) {
            return strtr($text, $v);
        }
        $v = array_map(fn ($x) => nl2br(e($x)), $v);
        $blocks = ['{payment_details}' => self::paymentDetails($p), '{payment_button}' => self::button('Open the payment in the dashboard', url('/admin/payments/'.$p->id))];
        if ($p->booking) {
            $blocks += [
                '{all_details}' => self::all($p, false), '{all_details_masked}' => self::all($p, true), '{booking_details}' => self::bookingDetails($p),
                '{travelers}' => self::travelers($p), '{travelers_masked}' => self::travelers($p, true), '{addons}' => self::addons($p),
                '{price_breakdown}' => self::priceBreakdown($p),
                '{booking_button}' => self::button('Open the booking in the dashboard', url('/admin/bookings/'.$p->booking_id)),
                '{retry_button}' => self::button('Try booking again', self::values($p)['{trip_url}']),
            ];
        }
        // a block on a line of its own would otherwise sit inside <p></p>
        $text = preg_replace('#<p>\s*(\{(?:'.implode('|', array_map(fn ($k) => preg_quote(trim($k, '{}'), '#'), array_keys($blocks))).')\})\s*</p>#', '$1', $text);

        // a line that was only a tag with no value (no remarks) leaves no empty paragraph behind
        return self::style(preg_replace('#<p>\s*</p>#', '', strtr($text, $v + $blocks)) ?? '');
    }

    /** The editor strips inline styles, so the basic ones are added back for email programs. */
    private static function style(string $html): string
    {
        return strtr($html, [
            '<h1>' => '<h1 style="margin:0 0 12px;font-size:24px;line-height:32px;color:#050505">',
            '<h2>' => '<h2 style="margin:0 0 12px;font-size:22px;line-height:30px;color:#050505">',
            '<p>' => '<p style="margin:0 0 16px">',
            '<ul>' => '<ul style="margin:0 0 16px;padding-left:20px">',
            '<ol>' => '<ol style="margin:0 0 16px;padding-left:20px">',
        ]);
    }
}
