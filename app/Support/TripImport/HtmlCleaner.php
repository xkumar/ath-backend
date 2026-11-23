<?php

namespace App\Support\TripImport;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Turns a piece of the old site's page (full of Word / Elementor markup) into the small, clean HTML the new site keeps:
 * a short list of tags, no attributes except a link's address, and links to the old site written as paths.
 */
final class HtmlCleaner
{
    private const RENAME = ['b' => 'strong', 'i' => 'em'];

    private const ALLOWED = ['p', 'strong', 'em', 'a', 'ul', 'ol', 'li', 'h3', 'h4', 'br', 'blockquote', 'table', 'thead', 'tbody', 'tr', 'th', 'td'];

    /** What is thrown away together with its content. */
    private const DROP = '.gallery-wrap, .itinerary__accordion-stats, .read-more, img, figure, iframe, form, button, input, select, textarea, video, audio, object, embed';

    /** @var list<string> the addresses written as paths so far (for the import report) */
    public array $internalLinks = [];

    /** @var list<string> the other links */
    public array $externalLinks = [];

    public function __construct(private OldPage $page) {}

    /** "https://www.acethehimalaya.com/namche-bazaar/" -> "/namche-bazaar/"; other addresses stay as they are; null when the link is not worth keeping. */
    public static function path(string $href): ?string
    {
        $href = trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($href === '' || str_starts_with($href, '#') || preg_match('~^(javascript|data|vbscript):~i', $href)) {
            return null;
        }
        if (preg_match('~^(?:https?:)?//(?:[a-z0-9-]+\.)*acethehimalaya\.com(?::\d+)?(/.*|\?.*|#.*)?$~i', $href, $m)) {
            $rest = $m[1] ?? '';

            return $rest === '' || $rest[0] !== '/' ? '/'.ltrim($rest, '/') : $rest;
        }

        return $href;
    }

    public static function isInternal(string $href): bool
    {
        return str_starts_with($href, '/') && ! str_starts_with($href, '//');
    }

    /** @param string $also more things (a CSS selector) to throw away, e.g. the heading the caller shows itself */
    public function clean(?DOMNode $node, string $also = ''): string
    {
        if (! $node) {
            return '';
        }
        $doc = new DOMDocument('1.0', 'UTF-8');
        $root = $doc->createElement('div');
        $doc->appendChild($root);
        $root->appendChild($doc->importNode($node, true));
        $q = new OldPage($doc->saveHTML($root) ?: '');   // a small page of its own, so the same selectors work
        $top = $q->one('body > div') ?? $q->doc->documentElement;
        if (! $top) {
            return '';
        }

        foreach ($q->all(self::DROP.($also !== '' ? ', '.$also : ''), $top) as $x) {
            $x->parentNode?->removeChild($x);
        }

        // info boxes become quotes: the box title in bold, then the text (the "read more" link goes)
        foreach ($q->all('.notice', $top) as $box) {
            $h = $q->one('h4, h3', $box);
            $body = $q->one('.readmore-text', $box) ?? $box;
            $title = $h ? $q->text($h) : '';
            $bq = $q->doc->createElement('blockquote');
            if ($title !== '') {
                $p = $q->doc->createElement('p');
                $b = $q->doc->createElement('strong');
                $b->appendChild($q->doc->createTextNode($title));
                $p->appendChild($b);
                $bq->appendChild($p);
            }
            foreach (iterator_to_array($body->childNodes) as $c) {
                if ($c === $h || ($c instanceof DOMElement && $c->tagName === 'a')) {
                    continue;
                }
                $bq->appendChild($c);
            }
            $box->parentNode?->replaceChild($bq, $box);
        }

        foreach (iterator_to_array($q->doc->getElementsByTagName('*')) as $el) {
            /** @var DOMElement $el */
            if ($el === $top || ! $el->parentNode) {
                continue;
            }
            $tag = strtolower($el->tagName);
            if (isset(self::RENAME[$tag])) {   // <b> and <i> are bold and italic too
                $new = $q->doc->createElement(self::RENAME[$tag]);
                while ($el->firstChild) {
                    $new->appendChild($el->firstChild);
                }
                $el->parentNode->replaceChild($new, $el);
                $el = $new;
                $tag = $el->tagName;
            }
            if (! in_array($tag, self::ALLOWED, true)) {
                $this->unwrap($el);

                continue;
            }
            $href = $tag === 'a' ? $el->getAttribute('href') : null;
            foreach (iterator_to_array($el->attributes) as $attr) {
                $el->removeAttribute($attr->name);
            }
            if ($tag === 'a') {
                $kept = $href !== null ? self::path($href) : null;
                if ($kept === null) {
                    $this->unwrap($el);

                    continue;
                }
                $el->setAttribute('href', $kept);
                self::isInternal($kept) ? $this->internalLinks[] = $kept : $this->externalLinks[] = $kept;
            }
        }

        $out = '';
        foreach ($top->childNodes as $c) {
            $out .= $q->doc->saveHTML($c);
        }

        return $this->tidy($out);
    }

    private function unwrap(DOMElement $el): void
    {
        $parent = $el->parentNode;
        while ($el->firstChild) {
            $parent->insertBefore($el->firstChild, $el);
        }
        $parent->removeChild($el);
    }

    private function tidy(string $html): string
    {
        $html = str_replace(["\u{00A0}", '<br>'], [' ', '<br/>'], $html);
        $html = preg_replace('~<p>(\s|&nbsp;|<br\s*/?>)*</p>~i', '', $html) ?? $html;
        $html = preg_replace('~[ \t]+~', ' ', $html) ?? $html;
        $html = preg_replace('~\n\s*\n+~', "\n", $html) ?? $html;

        return trim($html);
    }
}
