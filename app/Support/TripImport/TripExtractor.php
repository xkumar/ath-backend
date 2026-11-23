<?php

namespace App\Support\TripImport;

use Closure;
use DOMElement;
use RuntimeException;

/**
 * Reads one trip page of the current (WordPress) Ace the Himalaya site and returns its content as an array
 * (the same shape tools/extract_trip.py writes, so database/imports/*.json files and pages read here are imported the same way).
 * It only reads: pictures are returned as their web addresses and are downloaded by TripImporter.
 * Anything the page does not have comes back empty; nothing is invented.
 */
final class TripExtractor
{
    /**
     * @param  Closure(list<string>): array<string, string>|null  $fetchMany  gets the html of other pages at once (the full text of the reviews): addresses in, [address => html] out; null to skip those
     * @param  Closure(string, string): bool|null  $reviewKnown  tells whether a review (name, title) is on this site already: its page is not read again
     */
    public function __construct(private ?Closure $fetchMany = null, private ?Closure $reviewKnown = null) {}

    /** The trip address on the old site, checked: only Ace the Himalaya's own /trip/{name}/ pages are read. */
    public static function normalizeUrl(string $url): string
    {
        $url = trim($url);
        if (! preg_match('~^https?://(?:www\.)?acethehimalaya\.com/trip/([a-z0-9][a-z0-9-]*)/?(?:[?#].*)?$~i', $url, $m)) {
            throw new RuntimeException('Enter the address of a trip on the current site, like https://www.acethehimalaya.com/trip/everest-base-camp-trek/');
        }

        return 'https://www.acethehimalaya.com/trip/'.strtolower($m[1]).'/';
    }

    public function extract(string $html, string $url): array
    {
        $page = new OldPage($html);
        $clean = new HtmlCleaner($page);
        $text = fn ($n) => $page->text($n);

        $ov = $page->one('#tabOverview');
        if (! $ov) {
            throw new RuntimeException('This does not look like a trip page of the current site: its overview section was not found.');
        }
        $h1 = $page->one('h1', $ov) ?? $page->one('h1');
        $title = trim(preg_replace('~\s*[-–—]\s*\d+\s*Days?$~iu', '', $text($h1)) ?? '');
        if ($title === '') {
            throw new RuntimeException('This does not look like a trip page of the current site: no trip title was found.');
        }

        $d = ['source_url' => $url, 'title' => $title, 'slug' => basename(rtrim($url, '/'))];
        $d['seo'] = ['title' => $page->meta('og:title'), 'description' => $page->meta('description')];
        $d['lead'] = $text($page->one('.tripdetails-hero__desc', $ov));

        // the facts cards: Country, Duration, Difficulty, Activity, Best season, Start/End Point, Max. altitude, Accomodation, Meals
        $facts = [];
        foreach ($page->all('.c-card', $ov) as $c) {
            $name = $text($page->one('.c-card__title', $c));
            if ($name === '') {
                continue;
            }
            $v = $page->one('.c-card__content', $c);
            $tip = $v ? $page->one('[data-tooptip]', $v) : null;
            $facts[$name] = ['value' => $text($v), 'tip' => $tip?->getAttribute('data-tooptip') ?: null];
        }
        $d['facts'] = $facts;

        // prices: a group size table, or one "USD 220 / person"
        $tiers = [];
        foreach ($page->all('.grouped-price tbody tr', $ov) as $tr) {
            $tds = $page->all('td', $tr);
            if (count($tds) < 2) {
                continue;
            }
            [$a, $b] = [$text($tds[0]), $text($tds[1])];
            if (! preg_match('/(\d+)(?:\s*[-–]\s*(\d+))?/u', $a, $m) || ! preg_match('/\d/', $b)) {
                continue;
            }
            $tiers[] = ['min_pax' => (int) $m[1], 'max_pax' => isset($m[2]) && $m[2] !== '' ? (int) $m[2] : (int) $m[1], 'price' => (int) preg_replace('/\D/', '', $b)];
        }
        $d['price_tiers'] = $tiers;
        $single = $text($page->one('.price-details strong', $ov));
        $d['price'] = $single !== '' && preg_match('/\d/', $single) ? (int) preg_replace('/\D/', '', $single) : null;
        $btn = $page->one('#wetravel_button_widget', $ov) ?? $page->one('a[href*="wetravel.com"]');
        $d['wetravel_uuid'] = $btn && preg_match('/uuid=(\d+)/', $btn->getAttribute('href'), $m) ? $m[1] : null;

        $d['highlights'] = array_values(array_filter(array_map(fn ($li) => preg_replace('/\s+([.,;:])/u', '$1', $text($li)), $page->all('.trip__highlights li', $ov))));
        // the same points with their formatting (bold, italic, links), as the page shows them
        $d['highlights_html'] = [];
        foreach ($page->all('.trip__highlights li', $ov) as $li) {
            $inner = preg_match('~^<li>(.*)</li>$~s', $clean->clean($li), $m) ? trim($m[1]) : '';
            if ($inner !== '') {
                $d['highlights_html'][] = $inner;
            }
        }

        // the overview is the text box under the title (its heading is not always called "Overview")
        $overviewBox = $page->one('.trip__contents', $ov);
        foreach ($overviewBox ? [] : $page->all('h2', $ov) as $h) {
            if (str_contains($text($h), 'Overview') && $h->parentNode instanceof DOMElement) {
                $overviewBox = $h->parentNode;
                break;
            }
        }
        $d['overview_html'] = $overviewBox ? $clean->clean($overviewBox, 'h2') : '';

        // the short list of the days (a one-line summary for each day)
        $short = [];
        $shortHtml = [];
        foreach ($page->all('.short-itenerary__item', $ov) as $it) {
            if (preg_match('/(\d+)/', $text($page->one('.short-itenerary__item-day', $it)), $m)) {
                $short[(int) $m[1]] = $text($page->one('.short-itenerary__item-title', $it));
                $h = $clean->clean($page->one('.short-itenerary__item-title', $it));
                $shortHtml[(int) $m[1]] = preg_match('~<(?:strong|em|a)\b~', $h) ? $h : '';   // with its bold, italic and links; plain text stays plain
            }
        }
        $d['itinerary'] = $this->days($page, $clean, $short, $shortHtml);

        // what is included / excluded
        $incTab = $page->one('#tabIncludes');
        $inc = [];
        foreach ($incTab ? $page->all('.price-group-item', $incTab) : [] as $grp) {
            $h = $page->one('h3', $grp);
            foreach ($page->all('.list-tick', $grp) as $lst) {
                $kind = str_contains(' '.$lst->getAttribute('class').' ', ' excluded ') ? 'excluded' : 'included';
                foreach ($page->all('li', $lst) as $li) {
                    $inc[] = ['kind' => $kind, 'group' => $h ? $text($h) : null, 'text' => $text($li), 'html' => $this->inline($clean, $li)];
                }
            }
        }
        $d['inclusions_title'] = $incTab ? $text($page->one('h2', $incTab)) : '';
        $d['inclusions'] = array_values(array_filter($inc, fn ($r) => $r['text'] !== ''));

        // packing list
        $eq = $page->one('#tabEquipments');
        // the text between the heading and the gear lists (the old page nests a paragraph inside a paragraph, so the text can follow an empty one)
        $intro = null;
        if ($eq && ($h2 = $page->one('h2', $eq))) {
            $intro = $page->doc->createElement('div');
            for ($n = $h2->nextSibling; $n; $n = $n->nextSibling) {
                if ($n instanceof DOMElement && ($page->one('.equipment-items', $n) || str_contains(' '.$n->getAttribute('class').' ', ' equipment-items '))) {
                    break;
                }
                $intro->appendChild($n->cloneNode(true));
            }
        }
        $d['packing_intro'] = $intro ? $clean->clean($intro) : '';
        $pack = [];
        foreach ($eq ? $page->all('.equipment-items', $eq) : [] as $grp) {
            $cat = $text($page->one('h3', $grp));
            $img = $page->one('img', $grp);
            $key = $img ? strtolower(trim(preg_replace('/\s*GEARS AND EQUIPMENT/i', '', $img->getAttribute('alt')) ?? '')) : null;
            foreach ($page->all('li', $grp) as $li) {
                if (($t = $text($li)) !== '') {
                    $pack[] = ['category' => $cat, 'icon' => $key ?: null, 'text' => $t, 'html' => $this->inline($clean, $li)];
                }
            }
        }
        $d['packing'] = $pack;

        // map, elevation, video
        $mp = $page->one('#tabMaps');
        $file = $mp ? $page->one('a.download-pdf', $mp) : null;
        $mapImg = $mp ? $page->one('.trip-map-img img', $mp) : null;
        $d['map_image'] = $mapImg ? ($mapImg->getAttribute('data-src-img') ?: $mapImg->getAttribute('src') ?: null) : null;
        $d['map_file'] = $file ? ($file->getAttribute('href') ?: null) : null;
        $d['elevation'] = $this->elevation($page->scriptText);
        $vid = $page->one('#tabVideos');
        $frame = $vid ? $page->one('iframe', $vid) : null;
        $src = $frame ? ($frame->getAttribute('src') ?: $frame->getAttribute('data-src')) : '';
        $d['video_url'] = $src !== '' && preg_match('~(?:embed/|v=|youtu\.be/)([\w-]{6,})~', $src, $m) ? 'https://www.youtube.com/watch?v='.$m[1] : null;
        $d['video_title'] = $vid ? ($text($page->one('h2', $vid)) ?: null) : null;

        // FAQs
        $faqs = [];
        foreach (($ft = $page->one('#tabFaqs')) ? $page->all('.accordion__wrap', $ft) : [] as $wrap) {
            $g = $text($page->one('.trip-faqs__accordion-header', $wrap));
            foreach ($page->all('.accordion__item', $wrap) as $it) {
                $q = $text($page->one('.accordion__item-title', $it));
                if ($q !== '') {
                    $faqs[] = ['group' => $g, 'question' => $q, 'answer' => $clean->clean($page->one('.accordion__item-body', $it))];
                }
            }
        }
        $d['faqs'] = $faqs;

        [$d['good_to_know_intro'], $d['notices']] = $this->usefulInformation($page, $clean);
        $csi = $page->one('.notice--light-green');
        $csiBody = $csi ? ($page->one('.list-emptytick', $csi) ?? $csi) : null;
        $csiTitle = $csi ? $text($page->one('h2, h3, h4', $csi)) : '';
        $d['different'] = $csi ? ['title' => $csiTitle ?: 'Our CSI with Sambhav Nepal', 'body' => $clean->clean($csiBody, 'h2, h3, h4')] : null;

        // pictures at the top of the page, and the picture the page shares (the trip card)
        $gal = [];
        $seen = [];
        $banner = $page->one('.banner__with--gallery');
        foreach ($banner ? $page->all('img', $banner) : [] as $im) {
            $u = $im->getAttribute('data-src-img') ?: $im->getAttribute('src');
            if ($u === '' || str_contains($u, 'TC-BOTB') || str_starts_with($u, 'data:')) {
                continue;   // TC-BOTB is the Travellers' Choice badge
            }
            $base = preg_replace('/-\d+x\d+(\.\w+)$/', '$1', $u);
            if (isset($seen[$base])) {
                continue;
            }
            $seen[$base] = true;
            $gal[] = ['path' => $u, 'alt' => $im->getAttribute('alt')];
        }
        $d['gallery'] = $gal;
        $d['card_image'] = $page->meta('og:image');

        $d['reviews'] = $this->reviews($page);
        $vr = [];
        foreach ($page->all('.video__testimonials--slider .item') as $it) {
            $a = $page->one('a[href*="youtube"]', $it);
            if (! $a) {
                continue;
            }
            $im = $page->one('img', $it);
            $vr[] = ['title' => $text($page->one('.ace-card-review-title', $it)), 'youtube_url' => $a->getAttribute('href'), 'thumbnail' => $im ? ($im->getAttribute('data-src-img') ?: $im->getAttribute('src') ?: null) : null];
        }
        $d['video_reviews'] = $vr;
        $d['related'] = array_values(array_filter(array_map(function ($h) use ($page, $text) {
            $a = $page->one('a', $h) ?? ($h->parentNode instanceof DOMElement && $h->parentNode->tagName === 'a' ? $h->parentNode : null);

            return $a ? ['title' => $text($h), 'url' => $a->getAttribute('href')] : null;
        }, $page->all('.related--trips__content .title'))));

        // where the trip sits on the old site: "Home > Nepal > Trekking in Nepal > Trip"
        $d['breadcrumb'] = [
            'destination' => $text($page->one('a[href*="/destination/"]')) ?: null,
            'activity' => $text($page->one('a[href*="/activity/"]')) ?: null,
        ];

        // every link written in the pieces of text is made a path (https://www.acethehimalaya.com/x/ -> /x/)
        $d['links'] = ['internal' => array_values(array_unique($clean->internalLinks)), 'external' => array_values(array_unique($clean->externalLinks))];

        return $d;
    }

    /** @param array<int, string> $short */
    private function days(OldPage $page, HtmlCleaner $clean, array $short, array $shortHtml = []): array
    {
        $days = [];
        $tab = $page->one('#tabItinerary');
        foreach ($tab ? $page->all('.itinerary-items', $tab) : [] as $i => $el) {   // a one-day trip can have no itinerary tab
            $head = $page->text($page->one('.iti-dates', $el));
            if ($head === '' ) {
                continue;
            }
            if (preg_match('/^Day\s*0*(\d+)\s*(?:[-–—]\s*0*(\d+))?\s*[:.\-–—]?\s*(.*)$/isu', $head, $m)) {
                [$no, $title] = [(int) $m[1], trim($m[3])];
            } else {
                [$no, $title] = [$i + 1, $head];   // a heading in another form is still kept
            }
            $photos = [];
            foreach ($page->all('.gallery-wrap a', $el) as $a) {
                if ($a->getAttribute('href') !== '') {
                    $photos[] = ['path' => $a->getAttribute('href'), 'alt' => $a->getAttribute('data-caption')];
                }
            }
            $specs = [];   // the fact lines under the day: altitude, distance, duration, overnight, meals
            foreach ($page->all('.itinerary__specs-item', $el) as $item) {
                $line = $page->text($item);
                $kind = match (true) {
                    $line === '' => null,
                    (bool) preg_match('/^Max\.?\s*Altitude/i', $line) => 'altitude',
                    (bool) preg_match('/^(?:Trekking|Walking|Hiking)?\s*Distance\s*:/i', $line) => 'distance',
                    (bool) preg_match('/^Duration/i', $line) => 'duration',
                    (bool) preg_match('/^Overnight/i', $line) => 'overnight',
                    (bool) preg_match('/\b(?:breakfast|lunch|dinner|meals?)\b/i', $line) || str_contains($item->getAttribute('class'), '--not') => 'meals',
                    default => 'other',
                };
                if ($kind) {
                    $specs[] = ['kind' => $kind, 'text' => $line];
                }
            }
            $days[] = ['day_no' => $no, 'title' => $title !== '' ? $title : $head, 'summary' => ($short[$no] ?? '') !== '' ? $short[$no] : null, 'summary_html' => ($shortHtml[$no] ?? '') !== '' ? $shortHtml[$no] : null,
                'body' => $clean->clean($page->one('.itinerary-items-content', $el) ?? $page->one('.the-content', $el), '.itinerary__specs'), 'photos' => $photos, 'specs' => $specs];
        }

        return $days;
    }

    /** The inside of a list item with its bold, italic and links (no <li> around it); null when it has none of them. */
    private function inline(HtmlCleaner $clean, \DOMElement $li): ?string
    {
        $inner = preg_match('~^<li>(.*)</li>$~s', $clean->clean($li), $m) ? trim($m[1]) : '';

        return $inner !== '' && preg_match('~<(?:strong|em|a)\b~', $inner) ? $inner : null;
    }

    private function elevation(string $script): array
    {
        if (! preg_match('/(\[\s*\{\s*"day".*?\}\s*\])/s', $script, $m)) {
            return [];
        }
        $rows = json_decode($m[1], true);
        if (! is_array($rows)) {
            return [];
        }

        return array_values(array_map(fn ($e) => ['day' => $e['day'] ?? null, 'label' => trim(preg_replace('/[\s\x{00A0}]+/u', ' ', (string) ($e['location'] ?? '')) ?? ''), 'altitude_m' => (int) ($e['altitude'] ?? 0)], array_filter($rows, 'is_array')));
    }

    /** @return array{0: string, 1: list<array{title: string, body: string}>} the text before the first heading, and each heading with its text */
    private function usefulInformation(OldPage $page, HtmlCleaner $clean): array
    {
        // the "Related / Useful Information" box of the trip page: a short text, then a heading (h3) and the text under it, again and again
        $box = $page->one('.notice.related__info .notice-adon') ?? $page->one('.related__info .notice-adon');
        if (! $box) {
            $head = null;
            foreach ($page->all('h2') as $h) {
                if (str_starts_with($page->text($h), 'Useful Information')) {
                    $head = $h;
                    break;
                }
            }
            $box = $head ? $page->nextWithClass($head, 'notice-adon') : null;
        }
        if (! $box) {
            return ['', []];
        }
        $notices = [];
        $cur = null;
        $buf = [];
        $pre = [];
        $make = function (array $nodes) use ($page, $clean) {
            $wrap = $page->doc->createElement('div');
            foreach ($nodes as $n) {
                $wrap->appendChild($n->cloneNode(true));
            }

            return $clean->clean($wrap);
        };
        foreach ($box->childNodes as $ch) {
            if ($ch instanceof DOMElement && $ch->tagName === 'h3') {
                if ($cur !== null) {
                    $notices[] = ['title' => $cur, 'body' => $make($buf)];
                }
                [$cur, $buf] = [$page->text($ch), []];
            } elseif ($cur === null) {
                $pre[] = $ch;
            } else {
                $buf[] = $ch;
            }
        }
        if ($cur !== null) {
            $notices[] = ['title' => $cur, 'body' => $make($buf)];
        }

        return [$make($pre), $notices];
    }

    private function reviews(OldPage $page): array
    {
        $out = [];
        $tab = $page->one('#tabReviews');
        foreach ($tab ? $page->all('.review-tripadvisor__item-text', $tab) : [] as $it) {
            $a = $page->one('a[href]', $it);
            $r = ['name' => $page->text($page->one('.review-tripadvisor__author', $it)), 'title' => $page->text($page->one('.review-tripadvisor__title', $it)), 'url' => $a?->getAttribute('href')];
            $comment = $page->text($page->one('.review-tripadvisor__comment', $it));
            $r['body'] = trim($r['title'] !== '' ? (string) preg_replace('/'.preg_quote($r['title'], '/').'/u', '', $comment, 1) : $comment);
            if ($r['name'] !== '' || $r['body'] !== '') {
                $out[] = $r;
            }
        }

        // the page of each review has its full text (the trip page shows a short one); pages of reviews this site has already are skipped
        $want = [];
        foreach ($out as $r) {
            if ($r['url'] && $this->fetchMany && ! ($this->reviewKnown && ($this->reviewKnown)($r['name'], $r['title']))) {
                $want[$r['url']] = true;
            }
        }
        $pages = $want ? (($this->fetchMany)(array_keys($want)) ?: []) : [];
        foreach ($out as &$r) {
            $html = $r['url'] ? ($pages[$r['url']] ?? null) : null;
            if (! $html) {
                continue;
            }
            try {
                $t = new OldPage($html);
                if ($st = $t->one('.single-testimonial')) {
                    $full = trim(explode('Related Reviews', $t->text($st))[0]);
                    $full = trim(preg_replace('/^.*?By:\s*\S+(?: \S)?\s/su', '', $full) ?? $full);
                    if (mb_strlen($full) > mb_strlen($r['body'])) {
                        $r['body'] = $full;
                    }
                }
            } catch (\Throwable) {
                // the short text of the review stays
            }
        }

        return $out;
    }
}
