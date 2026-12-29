<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SeasonOffer;
use App\Models\Setting;
use Awcodes\Curator\Models\Media;

/** Everything from Site settings that the public site needs (header, footer, contact blocks, trust logos). */
class SiteController extends Controller
{
    public function show()
    {
        $s = Setting::pluck('value', 'key');
        $get = fn (string $k, $d = null) => $s[$k] ?? $d;
        $countries = collect(json_decode(file_get_contents(database_path('data/countries.json')), true))->mapWithKeys(fn ($c) => [$c[0] => $c[1]]);
        $dial = collect(json_decode(file_get_contents(database_path('data/countries.json')), true))->mapWithKeys(fn ($c) => [$c[0] => $c[2]]);
        $media = function ($id, $alt = null) {
            $m = Media::find(is_array($id) ? ($id[0] ?? null) : $id);
            if (! $m) {
                return null;
            }
            [$w, $h] = [$m->width, $m->height];
            if ((! $w || ! $h) && strtolower(pathinfo((string) $m->path, PATHINFO_EXTENSION)) === 'svg') {
                [$w, $h] = self::svgSize($m) ?? [$w, $h];   // an SVG has no pixel size in the library: it is read from the file, so the page can keep room for the picture
            }

            return ['url' => $m->url, 'alt' => $alt ?: ($m->alt ?? ''), 'width' => $w, 'height' => $h];
        };
        $digits = fn (?string $n) => preg_replace('/\D+/', '', (string) $n);

        $week = \App\Support\OfficeHours::week($get('office_hours_week'));

        $offer = SeasonOffer::active()->orderBy('ends_at')->first();

        return response()->json(['data' => [
            'offer' => $offer ? ['id' => $offer->id, 'text' => $offer->banner_text ?: $offer->title, 'ends_at' => $offer->ends_at->toIso8601String(), 'url' => $offer->banner_url ?: '/offers/'] : null,
            'logo' => $media($get('site_logo'), 'Ace the Himalaya'),
            'gtm_id' => preg_match('/^GTM-[A-Z0-9]{4,12}$/', (string) $get('gtm_id')) ? $get('gtm_id') : null,
            'experts' => collect($get('ace_experts', []))->map(function ($e) use ($dial, $countries, $media, $digits) {
                $number = trim(($dial[$e['phone_country'] ?? 'NP'] ?? '').' '.($e['phone'] ?? ''));

                return [
                    'name' => $e['name'] ?? '',
                    'country' => $countries[$e['phone_country'] ?? 'NP'] ?? null,
                    'country_code' => strtolower($e['phone_country'] ?? 'np'),
                    'photo' => $media($e['photo'] ?? null, $e['name'] ?? ''),
                    'phone' => $number,
                    'tel' => '+'.$digits($number),
                    'whatsapp_url' => ! empty($e['whatsapp']) ? 'https://wa.me/'.$digits($number) : null,
                    'show_in_header' => (bool) ($e['show_in_header'] ?? true),
                ];
            })->values(),
            'seo' => \App\Support\SeoSettings::forApi($s->all()),
            'head_office' => [
                'address' => $get('address'),
                'landlines' => collect($get('landlines', []))->map(fn ($n) => is_array($n) ? ($n['number'] ?? '') : $n)->filter()->values(),
                'hours' => $week,
                'hours_groups' => \App\Support\OfficeHours::groups($week),
                'time' => \App\Support\OfficeHours::line($week, $get('office_hours')),
                'note' => $get('office_hours') ?: null,
                'email' => $get('email'),
            ],
            'sos' => [
                'whatsapp' => $get('sos_whatsapp'),
                'whatsapp_url' => $get('sos_whatsapp') ? 'https://wa.me/'.$digits($get('sos_whatsapp')) : null,
                'mobile' => $get('sos_mobile'),
            ],
            'recommended' => collect($get('recommended', []))->map(fn ($r) => ['logo' => $media($r['logo'] ?? null, 'Recommended on '.($r['name'] ?? '')), 'url' => $r['url'] ?? null])->filter(fn ($r) => $r['logo'])->values(),
            'social' => collect(['facebook', 'facebook_group', 'instagram', 'youtube', 'tiktok', 'x_twitter'])->mapWithKeys(fn ($k) => [$k => $get($k)])->filter()->all(),
            'reviews' => collect(['tripadvisor', 'google', 'trustpilot', 'exped'])->mapWithKeys(fn ($k) => [$k => ['count' => $get("{$k}_review_count"), 'url' => $get("{$k}_url")]])->all(),
            'award' => ['show' => (bool) $get('tripadvisor_award_show', true), 'logo' => $media($get('tripadvisor_award_logo'), 'Tripadvisor Travelers\' Choice, Best of the Best 2026')],
            'footer' => [
                'legal' => ['tourism_license_no' => trim((string) $get('tourism_license_no')) ?: null, 'company_reg_no' => trim((string) $get('company_reg_no')) ?: null],
                'ask_ai' => \App\Support\AskAi::forApi($s->all()),
                'newsletter' => ['heading' => $get('footer_newsletter_heading') ?: 'Sign up for our newsletter', 'text' => $get('footer_newsletter_text'), 'note' => $get('footer_newsletter_note')],
                'associated' => [
                    'heading' => $get('footer_associated_heading') ?: "We're associated with",
                    'items' => collect($get('footer_associated', []))->map(fn ($i) => ['title' => $i['title'] ?? '', 'image' => $media($i['image'] ?? null, $i['title'] ?? '')])->filter(fn ($i) => $i['image'])->values()->all(),
                ],
            ],
            'co2' => ['show' => (bool) $get('co2_show', false), 'logo' => $media($get('co2_logo'), 'Websites supporting climate projects'), 'url' => $get('co2_url')],
        ]]);
    }

    /** The size of an SVG from its width and height, or else its viewBox; null when it cannot be read. */
    private static function svgSize(Media $m): ?array
    {
        try {
            $head = substr((string) \Illuminate\Support\Facades\Storage::disk($m->disk ?: 'public')->get($m->path), 0, 4096);
        } catch (\Throwable) {
            return null;
        }
        if (! preg_match('~<svg\b[^>]*>~is', $head, $tag)) {
            return null;
        }
        $num = fn (string $a) => preg_match('~\s'.$a.'\s*=\s*["\']\s*([\d.]+)(?:px)?\s*["\']~i', $tag[0], $x) ? (float) $x[1] : null;
        [$w, $h] = [$num('width'), $num('height')];
        if ((! $w || ! $h) && preg_match('~viewBox\s*=\s*["\']\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)~i', $tag[0], $v)) {
            [$w, $h] = [(float) $v[1], (float) $v[2]];
        }

        return $w && $h ? [(int) round($w), (int) round($h)] : null;
    }
}
