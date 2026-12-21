<?php

namespace App\Support;

use App\Models\Setting;
use App\Support\IconRegistry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Imagick\Driver;
use Intervention\Image\ImageManager;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;

/** The "Download PDF" of a trip page: name, excerpt, facts, overview, itinerary, includes/excludes and price, with a header and footer on every page. */
class TripPdf
{
    /** @param array<string,mixed> $trip the trip as the API returns it (TripController::show) */
    public static function render(array $trip): string
    {
        $contact = self::contact();
        $html = self::html($trip);

        return self::mpdf($trip, $html, $contact);
    }

    /** The body of the PDF as html (what the PDF library draws). @param array<string,mixed> $trip */
    public static function html(array $trip): string
    {
        return view('pdf.trip', [
            't' => $trip,
            'tripUrl' => str_replace('//localhost', '//127.0.0.1', rtrim((string) config('app.frontend_url'), '/')).'/trip/'.($trip['slug'] ?? '').'/',   // (the PDF library drops links to a bare "localhost")
            'facts' => self::facts($trip),
            'overview' => self::clean($trip['overview'] ?? ''),
            'days' => collect($trip['itinerary'] ?? [])->map(fn ($d) => $d + [
                'summary_html' => self::clean($d['summary'] ?? ''),
                'body_html' => self::clean($d['body'] ?? ''),
                'photo_files' => collect($d['photos'] ?? [])->take(3)->map(fn ($p) => self::photo($p['url'] ?? '', 480, 320))->filter()->values()->all(),
                'rows' => self::dayRows($d['stats'] ?? []),
            ])->all(),
            'groups' => collect($trip['inclusions']['groups'] ?? [])->map(fn ($g) => ['name' => $g['name'], 'html' => self::checklist(self::clean($g['html']), resource_path('pdf/tick.png'))])->filter(fn ($g) => $g['html'] !== '')->values()->all(),
            'excludes' => self::checklist(self::clean($trip['inclusions']['excludes']['html'] ?? ''), resource_path('pdf/cross.png')),
            ...self::mapParts($trip),
            'faqs' => collect($trip['faqs'] ?? [])->map(fn ($g) => ['name' => $g['name'], 'items' => collect($g['items'])->map(fn ($i) => ['question' => $i['question'], 'answer' => self::clean($i['answer'])])->all()])->all(),
            'tiers' => $trip['offer'] ?? null ? ($trip['price']['offer_tiers'] ?? []) : ($trip['price']['tiers'] ?? []),
        ])->render();
    }

    /** The map picture, the elevation chart and the distance table of a trip, as the PDF draws them. @return array{mapFile: ?string, chart: ?string, distance: ?array} */
    private static function mapParts(array $trip): array
    {
        return [
            'mapFile' => ($trip['map']['image'] ?? null) ? self::photo($trip['map']['image'], 1200, null) : null,
            'chart' => self::elevationChart($trip['map']['elevation'] ?? []),
            'distance' => $trip['map']['distance'] ?? null,
        ];
    }

    /** True when a trip has a map, an elevation profile or a distance table to put in the "distance" PDF. */
    public static function hasMapParts(array $trip): bool
    {
        $m = self::mapParts($trip);

        return $m['mapFile'] || $m['chart'] || ($m['distance'] && count($m['distance']['rows'] ?? []));
    }

    /** The internal "distance" PDF (/api/trips/{slug}/distance): the map, the elevation graph and the distance table, with the contact line in the footer. @param array<string,mixed> $trip */
    public static function renderDistance(array $trip): string
    {
        $html = view('pdf.trip-distance', ['t' => $trip] + self::mapParts($trip))->render();

        return self::mpdf($trip, $html, self::contact(), 'pdf.footer-distance');
    }

    /** True when a trip has a packing list to put in the packing list PDF. */
    public static function hasPacking(array $trip): bool
    {
        return collect($trip['packing']['groups'] ?? [])->contains(fn ($g) => count($g['items'] ?? []) > 0);
    }

    /** The packing list PDF (/api/trips/{slug}/packing-list): "{trip} - Packing List", every category with its icon and every item as "Title - quantity" with its description; the contact line of the distance PDF in the footer. @param array<string,mixed> $trip */
    public static function renderPacking(array $trip): string
    {
        $inline = fn (?string $html) => trim(preg_replace('#</?p\b[^>]*>#i', '', self::clean($html)));
        $groups = collect($trip['packing']['groups'] ?? [])->map(fn ($g) => [
            'name' => $g['name'],
            'icon_file' => self::packingIcon((string) ($g['icon'] ?? '')),
            'note_html' => self::clean($g['note'] ?? ''),
            'items' => collect($g['items'] ?? [])->map(fn ($i) => [
                'text' => $i['text'], 'quantity' => $i['quantity'] ?? null, 'description_html' => $inline($i['description'] ?? ''),
            ])->all(),
        ])->filter(fn ($g) => count($g['items']))->values()->all();

        $html = view('pdf.trip-packing', [
            't' => $trip, 'groups' => $groups,
            'intro' => self::clean($trip['packing']['intro'] ?? ''), 'note' => self::clean($trip['packing']['note'] ?? ''),
        ])->render();

        return self::mpdf($trip, $html, self::contact(), 'pdf.footer-distance', 0.04, false);   // a lighter watermark: this list is mostly small text
    }

    /** A packing icon as an svg file the PDF can draw: the icon in its own colours, centred in a light blue filled circle (as on the trip page). */
    public static function packingIcon(string $name): ?string
    {
        $i = IconRegistry::all()[$name] ?? null;
        if (! $i) {
            return null;
        }
        $path = storage_path('app/mpdf/icons/packing-circle-'.$name.'-'.substr(md5($i['body'].$i['viewBox']), 0, 8).'.svg');
        if (! is_file($path)) {
            @mkdir(dirname($path), 0775, true);
            [, , $w, $h] = array_map('floatval', preg_split('/[\s,]+/', trim($i['viewBox'])) + [0, 0, 24, 24]);
            $body = $i['body'];
            // a picture inside an svg (the "General" icon) is a png: it is drawn as a plain image, which the PDF library handles
            if (IconRegistry::isPicture($i) && preg_match('#href="(data:image/(?:png|jpe?g);base64,[^"]+)"#', $body, $m)) {
                $body = '<image x="0" y="0" width="'.$w.'" height="'.$h.'" xlink:href="'.$m[1].'"/>';
            }
            $k = 26 / max($w, $h);   // the icon is 26 of the circle's 44
            file_put_contents($path, '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 44 44" width="44" height="44">'
                .'<circle cx="22" cy="22" r="22" fill="#EBF1FE"/>'
                .'<g transform="translate('.round(22 - $w * $k / 2, 3).' '.round(22 - $h * $k / 2, 3).') scale('.round($k, 5).')">'.$body.'</g></svg>');
        }

        return $path;
    }

    private static function mpdf(array $trip, string $html, array $contact, string $footer = 'pdf.footer', float $watermark = 0.07, bool $shrinkTables = true): string
    {
        $fonts = (new FontVariables)->getDefaults();
        $mpdf = new Mpdf([
            'mode' => 'utf-8', 'format' => 'A4',
            'margin_left' => 16, 'margin_right' => 16, 'margin_top' => 30, 'margin_bottom' => 24, 'margin_header' => 0, 'margin_footer' => 8,
            'tempDir' => storage_path('app/mpdf'),
            'fontDir' => array_merge((new ConfigVariables)->getDefaults()['fontDir'], [resource_path('fonts/inter')]),
            'fontdata' => $fonts['fontdata'] + ['inter' => ['R' => 'Inter-Regular.ttf', 'B' => 'Inter-Bold.ttf', 'I' => 'Inter-Regular.ttf', 'BI' => 'Inter-Bold.ttf'], 'intersemi' => ['R' => 'Inter-SemiBold.ttf', 'B' => 'Inter-SemiBold.ttf', 'I' => 'Inter-SemiBold.ttf', 'BI' => 'Inter-SemiBold.ttf']],
            'default_font' => 'inter', 'default_font_size' => 10,
        ]);
        // the logo, faint, in the middle of every page and behind the text
        $mpdf->SetWatermarkImage(resource_path('pdf/ace-logo-black.png'), $watermark, [110, 67.5], 'P');
        $mpdf->showWatermarkImage = true;
        $mpdf->watermarkImgBehind = true;
        $mpdf->shrink_tables_to_fit = $shrinkTables ? 1 : 0;   // (off for the packing list: a table at the foot of a page must not be drawn smaller than the others)
        $mpdf->SetTitle($trip['display_title'].' | Ace the Himalaya');
        $mpdf->SetAuthor('Ace the Himalaya');
        $mpdf->SetHTMLHeader(view('pdf.header', ['logo' => resource_path('pdf/ace-logo-black.png'), 'slogan' => resource_path('pdf/slogan.png')])->render());
        $mpdf->SetHTMLFooter(view($footer, ['c' => $contact])->render());
        $mpdf->WriteHTML(file_get_contents(resource_path('pdf/trip.css')), \Mpdf\HTMLParserMode::HEADER_CSS);
        $mpdf->WriteHTML($html, \Mpdf\HTMLParserMode::HTML_BODY);

        return $mpdf->Output('', 'S');
    }


    /** Each list item as a row with a tick (or cross) in its own cell, so the mark sits level with the first line of the text. */
    public static function checklist(string $html, string $icon): string
    {
        if ($html === '' || ! preg_match_all('#<li\b[^>]*>(.*?)</li>#is', $html, $m) || ! count($m[1])) {
            return $html;
        }
        $rows = collect($m[1])->map(fn ($li) => '<tr><td width="14" style="vertical-align: top; padding: 2.5pt 0 0 0;"><img src="'.$icon.'" style="width: 9pt; height: 9pt;" alt=""></td><td style="vertical-align: top; padding: 0 0 5pt 4pt;">'.trim($li).'</td></tr>')->implode('');

        return '<table width="100%">'.$rows.'</table>';
    }

    /** The facts under a day, one line each: "Max. Altitude: Kathmandu (1,400 m/4,593 ft)". @return list<array{label: string, value: string}> */
    private static function dayRows(array $st): array
    {
        $rows = [];
        if (! empty($st['altitudes'])) {
            $rows[] = ['label' => 'Max. Altitude', 'value' => collect($st['altitudes'])->map(fn ($a) => (($a['place'] ?? '') ? $a['place'].' ' : '').'('.number_format($a['m']).' m/'.number_format($a['ft']).' ft)')->implode(', ')];
        }
        foreach ($st['activities'] ?? [] as $a) {
            $rows[] = ['label' => $a['label'] ?? ucfirst($a['type'] ?? ''), 'value' => $a['value']];
        }
        if (! empty($st['distance'])) {
            $rows[] = ['label' => 'Trekking distance', 'value' => $st['distance']];
        }
        if (! empty($st['driving_distance'])) {
            $rows[] = ['label' => 'Driving distance', 'value' => $st['driving_distance']];
        }
        if (! empty($st['overnight'])) {
            $rows[] = ['label' => 'Overnight', 'value' => $st['overnight']];
        }
        if (! empty($st['meals'])) {
            $rows[] = ['label' => 'Meals', 'value' => $st['meals']];
        }

        return $rows;
    }

    /** An icon of the registry as an svg file the PDF can draw (grey lines). */
    public static function icon(string $name): ?string
    {
        $i = IconRegistry::all()[$name] ?? null;
        if (! $i) {
            return null;
        }
        $path = storage_path('app/mpdf/icons/'.$name.'-'.substr(md5($i['body'].$i['viewBox']), 0, 8).'.svg');
        if (! is_file($path)) {
            @mkdir(dirname($path), 0775, true);
            file_put_contents($path, '<svg xmlns="http://www.w3.org/2000/svg" viewBox="'.$i['viewBox'].'" width="24" height="24" fill="none" stroke="#55554f" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">'.$i['body'].'</svg>');
        }

        return $path;
    }

    /** A picture of the site as a small jpg file (cropped to $w x $h, or only shrunk to $w wide when $h is null). Null when the file is not on this server. */
    public static function photo(string $url, int $w, ?int $h): ?string
    {
        $rel = str_contains($url, '/storage/') ? substr($url, strpos($url, '/storage/') + 9) : null;
        $src = $rel ? Storage::disk('public')->path(rawurldecode($rel)) : null;
        if (! $src || ! is_file($src)) {
            return null;
        }
        $out = storage_path('app/mpdf/photos/'.md5($src.filemtime($src).$w.'x'.$h).'.jpg');
        if (! is_file($out)) {
            @mkdir(dirname($out), 0775, true);
            try {
                $img = (new ImageManager(new Driver))->read($src);
                $h ? $img->cover($w, $h) : $img->scaleDown(width: $w);
                $img->toJpeg(72)->save($out);
            } catch (\Throwable $e) {
                report($e);

                return null;
            }
        }

        return $out;
    }

    /** The elevation profile as an svg picture: the day along the bottom, the altitude up the side. @param list<array{day?: mixed, label?: string, altitude_m: int}> $stops */
    public static function elevationChart(array $stops): ?string
    {
        $stops = array_values(array_filter($stops, fn ($s) => ! empty($s['altitude_m'])));
        if (count($stops) < 2) {
            return null;
        }
        $W = 700; $H = 250; $l = 56; $r = 24; $t = 26; $b = 44;
        $alts = array_column($stops, 'altitude_m');
        $min = floor((min($alts) - 200) / 500) * 500;
        $max = ceil((max($alts) + 100) / 500) * 500;
        $y = fn ($a) => $t + ($H - $t - $b) * (1 - ($a - $min) / max(1, $max - $min));

        // one band per day, side by side; the stops of a day sit inside its band and the day's number is centred under it
        $byDay = [];
        foreach ($stops as $i => $s) {
            $d = (int) (preg_replace('/\D+/', '', (string) ($s['day'] ?? '')) ?: ($i + 1));
            $byDay[$d][] = $s;
        }
        ksort($byDay);
        $first = array_key_first($byDay); $last = array_key_last($byDay);
        $n = $last - $first + 1;
        $band = ($W - $l - $r) / $n;
        $points = [];
        foreach ($byDay as $d => $list) {
            foreach ($list as $k => $s) {
                $points[] = ['x' => $l + $band * ($d - $first) + $band * ($k + 0.5) / count($list), 'y' => $y($s['altitude_m']), 'alt' => $s['altitude_m']];
            }
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$W.' '.$H.'" width="'.$W.'" height="'.$H.'">';
        // altitude up the side
        for ($g = $min; $g <= $max; $g += 500) {
            $svg .= '<line x1="'.$l.'" y1="'.$y($g).'" x2="'.($W - $r).'" y2="'.$y($g).'" stroke="#e4e4e0" stroke-width="1"/><text x="'.($l - 6).'" y="'.($y($g) + 3).'" font-size="9" fill="#000" text-anchor="end">'.number_format($g).'</text>';
        }
        $svg .= '<text transform="translate(12 '.(($t + $H - $b) / 2).') rotate(-90)" font-size="9" font-weight="bold" fill="#000" text-anchor="middle">Altitude (m)</text>';
        // the day along the bottom
        for ($d = $first; $d <= $last; $d++) {
            $x0 = $l + $band * ($d - $first);
            $svg .= '<line x1="'.round($x0, 1).'" y1="'.$t.'" x2="'.round($x0, 1).'" y2="'.($H - $b + 4).'" stroke="#e4e4e0" stroke-width="1"/>';
            $svg .= '<text x="'.round($x0 + $band / 2, 1).'" y="'.($H - $b + 16).'" font-size="9" fill="#000" text-anchor="middle">'.$d.'</text>';
        }
        $svg .= '<line x1="'.($W - $r).'" y1="'.$t.'" x2="'.($W - $r).'" y2="'.($H - $b + 4).'" stroke="#e4e4e0" stroke-width="1"/>';
        $svg .= '<text x="'.(($l + $W - $r) / 2).'" y="'.($H - 6).'" font-size="9" font-weight="bold" fill="#000" text-anchor="middle">Day</text>';
        $svg .= '<line x1="'.$l.'" y1="'.($H - $b).'" x2="'.($W - $r).'" y2="'.($H - $b).'" stroke="#000" stroke-width="1"/>';
        // the profile
        $pts = collect($points)->map(fn ($p) => round($p['x'], 1).','.round($p['y'], 1))->implode(' ');
        $svg .= '<polygon points="'.round($points[0]['x'], 1).','.($H - $b).' '.$pts.' '.round(end($points)['x'], 1).','.($H - $b).'" fill="#EFBF04" fill-opacity="0.22"/>';
        $svg .= '<polyline points="'.$pts.'" fill="none" stroke="#050505" stroke-width="2" stroke-linejoin="round"/>';
        foreach ($points as $p) {
            $svg .= '<circle cx="'.round($p['x'], 1).'" cy="'.round($p['y'], 1).'" r="3.2" fill="#EFBF04" stroke="#050505" stroke-width="1.4"/>';
            $svg .= '<text x="'.round($p['x'], 1).'" y="'.round($p['y'] - 8, 1).'" font-size="8.5" font-weight="bold" fill="#000" text-anchor="middle">'.number_format($p['alt']).'</text>';
        }
        $svg .= '</svg>';
        $path = storage_path('app/mpdf/chart-'.md5($svg).'.svg');
        if (! is_file($path)) {
            file_put_contents($path, $svg);
        }

        return $path;
    }

    /** How long a built PDF is kept (and may be kept by browsers and a CDN). */
    public const TTL_SECONDS = 600;

    /**
     * The PDF, kept for ten minutes so repeated downloads do not rebuild it. When many people ask for a trip that has no
     * kept copy at the same moment, only one builds it: the others wait for that copy instead of each building their own.
     */
    public static function cached(array $trip, int $tripId): string
    {
        $path = "pdf-cache/trip-{$tripId}.pdf";
        $disk = Storage::disk('local');
        $fresh = fn () => $disk->exists($path) && $disk->lastModified($path) > now()->subSeconds(self::TTL_SECONDS)->getTimestamp();
        if ($fresh()) {
            return $disk->get($path);
        }

        try {
            return Cache::lock("trip-pdf-build-{$tripId}", 60)->block(30, function () use ($trip, $path, $disk, $fresh) {
                if ($fresh()) {   // built by whoever held the lock before us
                    return $disk->get($path);
                }
                $pdf = self::render($trip);
                $disk->put($path, $pdf);

                return $pdf;
            });
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            // the builder is taking unusually long: serve the last copy if there is one, else build it ourselves
            return $disk->exists($path) ? $disk->get($path) : self::render($trip);
        }
    }

    /** @return array{email: string, phone: string, site: string} */
    public static function contact(): array
    {
        $s = Setting::pluck('value', 'key');
        // every landline of Site settings
        $phone = collect($s['landlines'] ?? [])->map(fn ($n) => is_array($n) ? ($n['number'] ?? '') : $n)->filter()->implode(', ');

        return [
            'email' => (string) ($s['email'] ?? 'info@acethehimalaya.com'),
            'phone' => (string) ($phone ?: '+977 1 4523719'),
            'site' => preg_replace('#^https?://#', '', rtrim(config('app.frontend_url'), '/')),
        ];
    }

    /** @return list<array{label: string, value: string}> */
    private static function facts(array $t): array
    {
        $f = $t['facts'];
        $rows = [
            ['Country', $f['country'] ?? null],
            ['Duration', ($f['duration_days'] ?? null) ? $f['duration_days'].((int) $f['duration_days'] === 1 ? ' day' : ' days') : null],
            ['Difficulty', $f['difficulty']['name'] ?? null],
            ['Activity', $f['activity'] ?? null],
            ['Max altitude', ($f['max_altitude_m'] ?? null) ? number_format($f['max_altitude_m']).' m / '.number_format($f['max_altitude_ft']).' ft' : null],
            ['Best season', $f['best_season'] ?? null],
            ['Accommodation', $f['accommodation'] ?? null],
            ['Meals', $f['meals'] ?? null],
            ['Starts in', $f['start_place'] ?? null],
            ['Ends in', $f['end_place'] ?? null],
        ];

        return collect($rows)->filter(fn ($r) => filled($r[1]))->map(fn ($r) => ['label' => $r[0], 'value' => (string) $r[1]])->values()->all();
    }

    /** Text only: pictures, videos and scripts are left out, and empty paragraphs are dropped. */
    public static function clean(?string $html): string
    {
        $html = (string) $html;
        $html = preg_replace('#<(script|style|iframe|video|figure|svg|noscript)\b[^>]*>.*?</\1>#is', '', $html);
        $html = preg_replace('#<img\b[^>]*>#i', '', $html);
        $html = preg_replace('#<p>(\s|&nbsp;|<br\s*/?>)*</p>#i', '', $html);
        // a list item's text sits right next to its bullet (tick, cross), not under it
        $html = preg_replace(['#<li([^>]*)>\s*<p>#i', '#</p>\s*</li>#i'], ['<li$1>', '</li>'], $html);

        // links inside the site ("/trip/...") must still work from a PDF: make them full addresses
        // (the PDF library drops links to a bare "localhost", so the development site is addressed by its number)
        $site = str_replace('//localhost', '//127.0.0.1', rtrim(config('app.frontend_url'), '/'));
        $html = preg_replace_callback('#(<a\b[^>]*?\bhref=)(["\'])(/[^"\']*)\2#i', fn ($m) => $m[1].$m[2].$site.$m[3].$m[2], $html);

        return trim($html);
    }
}
