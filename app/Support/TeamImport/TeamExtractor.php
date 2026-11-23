<?php

namespace App\Support\TeamImport;

use App\Support\PostImport\PostCleaner;
use App\Support\TripImport\OldPage;
use RuntimeException;

/**
 * Reads one team member's page of the current (WordPress) site: name, designation, biography, photo, SEO text, and the picture sections
 * (the "Photo Gallery" and "Certificate & Achievements" sections further down the page). It only reads; pictures stay web addresses.
 */
final class TeamExtractor
{
    public static function normalizeUrl(string $url): string
    {
        $url = trim($url);
        if (! preg_match('~^https?://(?:www\.)?acethehimalaya\.com/team/([a-z0-9][a-z0-9-]*)/?(?:[?#].*)?$~i', $url, $m)) {
            throw new RuntimeException('Enter the address of a team member on the current site, like https://www.acethehimalaya.com/team/prem-k-khatry/');
        }

        return 'https://www.acethehimalaya.com/team/'.strtolower($m[1]).'/';
    }

    public function extract(string $html, string $url): array
    {
        $page = new OldPage($html);
        $main = $page->one('section.page-content__section');
        $h1 = $main ? $page->one('h1', $main) : null;
        $name = $h1 ? $page->text($h1) : '';
        if (! $main || $name === '') {
            throw new RuntimeException('This does not look like a team member page of the current site: no name was found.');
        }

        // the biography: the text boxes of the first section, cleaned (headings, links, bold and italic stay)
        $clean = new PostCleaner;
        $bio = '';
        foreach ($page->all('.page-content__area', $main) as $area) {
            $bio .= "\n".$clean->clean($area);
        }
        $bio = trim((string) preg_replace('~<img\b[^>]*>~i', '', $bio));
        [$intro, $more] = self::split($bio);

        // picture sections: "Photo Gallery" (fancybox group userPhoto) and "Certificate & Achievements" (usercertificate)
        $galleries = [];
        $certificates = [];
        $sections = 0;
        foreach ($page->all('section') as $sec) {
            $cls = ' '.$sec->getAttribute('class').' ';
            if ($sec === $main || (! str_contains($cls, 'gallery__wrap') && ! str_contains($cls, 'certificate-merit'))) {
                continue;
            }
            $pics = [];
            foreach ($page->all('a[data-fancybox]', $sec) as $a) {
                if (($u = $a->getAttribute('href')) !== '') {
                    $pics[] = $u;
                }
            }
            if (! $pics) {
                foreach ($page->all('img', $sec) as $im) {
                    if (($u = $im->getAttribute('data-src-img') ?: $im->getAttribute('src')) !== '' && ! str_starts_with($u, 'data:')) {
                        $pics[] = $u;
                    }
                }
            }
            $pics = array_values(array_unique($pics));
            if (! $pics) {
                continue;
            }
            $title = $page->text($page->one('h2, h3', $sec));
            $isCertificates = str_contains($cls, 'certificate-merit') && (preg_match('/certif|licen[sc]e|diploma|award|achiev|training/i', $title) || $title === '');
            if ($isCertificates) {
                array_push($certificates, ...$pics);
            } else {
                $galleries[] = ['title' => $title !== '' ? $title : 'Photos', 'pictures' => $pics];   // a picture section that is not about certificates is a gallery
            }
            $sections++;
        }

        $siteTitle = $page->one('title') ? $page->text($page->one('title')) : '';

        return [
            'source_url' => $url,
            'slug' => basename(rtrim($url, '/')),
            'name' => $name,
            'designation' => $page->text($page->one('.designation', $main)) ?: null,
            'intro' => $intro,
            'more_info' => $more,
            'photo' => $page->meta('og:image'),
            'galleries' => $galleries,
            'certificates' => array_values(array_unique($certificates)),
            'banner' => count($page->all('section.page-hero__section img')) ? true : false,
            'seo' => ['title' => trim((string) preg_replace('/\s*[|–-]\s*Ace the Himalaya\s*$/iu', '', $siteTitle)) ?: null, 'description' => $page->meta('description')],
            'links' => ['internal' => array_values(array_unique($clean->internalLinks)), 'external' => array_values(array_unique($clean->externalLinks))],
        ];
    }

    /** The first paragraph is the intro; everything after it is "More info". @return array{0: ?string, 1: ?string} */
    public static function split(string $html): array
    {
        $html = trim($html);
        if ($html === '') {
            return [null, null];
        }
        if (preg_match('~^(<p>.*?</p>)\s*(.*)$~s', $html, $m)) {
            return [$m[1], trim($m[2]) ?: null];
        }

        return [$html, null];   // starts with a heading or a list: all of it is the intro
    }
}
