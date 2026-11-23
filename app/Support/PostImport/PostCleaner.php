<?php

namespace App\Support\PostImport;

use App\Support\TripImport\HtmlCleaner;
use App\Support\TripImport\OldPage;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Turns the text of a blog post of the old (WordPress) site into the HTML the post editor keeps: paragraphs, headings (h2-h4), lists,
 * tables, quotes, links and pictures. A picture with a caption becomes <p><img>Caption</p>, which is how the editor stores it.
 * Word/Elementor leftovers (spans, classes, styles) are dropped; links to the old site are written as paths (/namche-bazaar/).
 */
final class PostCleaner
{
    private const KEEP = ['p', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'strong', 'em', 'u', 's', 'a', 'img', 'br', 'hr', 'blockquote', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'sub', 'sup', 'code', 'pre'];

    private const RENAME = ['b' => 'strong', 'i' => 'em', 'strike' => 's', 'del' => 's', 'h1' => 'h2', 'h5' => 'h4', 'h6' => 'h4', 'caption' => 'p'];

    private const DROP = 'form, button, input, select, textarea, video, audio, object, embed, canvas, nav, aside, .sharedaddy, .addtoany_share_save_container, .wp-block-buttons';

    private const INLINE = ['a', 'strong', 'em', 'u', 's', 'br', 'sub', 'sup', 'code', 'img'];

    /** @var list<string> addresses of the old site, written as paths */
    public array $internalLinks = [];

    /** @var list<string> */
    public array $externalLinks = [];

    /** @var list<string> the videos and other embedded content that became a link */
    public array $embeds = [];

    public int $tables = 0;

    public function clean(?DOMNode $node): string
    {
        if (! $node) {
            return '';
        }
        $doc = new DOMDocument('1.0', 'UTF-8');
        $root = $doc->createElement('div');
        $doc->appendChild($root);
        $root->appendChild($doc->importNode($node, true));
        $q = new OldPage($doc->saveHTML($root) ?: '');
        $top = $q->one('body > div > *') ?? null;   // the copy of the node
        if (! $top) {
            return '';
        }
        // the article element itself is only the box: work on what it holds
        $box = $top;
        $d = $q->doc;

        foreach ($q->all(self::DROP, $box) as $x) {
            $x->parentNode?->removeChild($x);
        }
        $this->embeds($q, $box);
        $this->figures($q, $box);
        $this->images($q, $box);

        foreach (iterator_to_array($d->getElementsByTagName('*')) as $el) {
            /** @var DOMElement $el */
            if ($el === $box || ! $el->parentNode || ! $this->inside($el, $box)) {
                continue;
            }
            $tag = strtolower($el->tagName);
            if (isset(self::RENAME[$tag])) {
                $el = $this->rename($el, self::RENAME[$tag]);
                $tag = $el->tagName;
            }
            if (! in_array($tag, self::KEEP, true)) {
                $this->unwrap($el);

                continue;
            }
            $this->attributes($el, $tag);
        }

        $this->wrapLoose($d, $box);
        $this->prune($q, $box);
        $this->tables += count($q->all('table', $box));

        $out = '';
        foreach ($box->childNodes as $c) {
            $out .= $d->saveHTML($c);
        }

        return $this->tidy($out);
    }

    private function inside(DOMNode $n, DOMNode $box): bool
    {
        for ($p = $n->parentNode; $p; $p = $p->parentNode) {
            if ($p === $box) {
                return true;
            }
        }

        return false;
    }

    /** A video or other embedded page cannot live in the editor: it becomes a paragraph with a link to it. */
    private function embeds(OldPage $q, DOMElement $box): void
    {
        foreach ($q->all('iframe', $box) as $f) {
            $src = $f->getAttribute('src') ?: $f->getAttribute('data-src');
            $a = $q->doc->createElement('a');
            if (preg_match('~(?:youtube(?:-nocookie)?\.com/embed/|youtu\.be/)([\w-]{6,})~', $src, $m)) {
                $href = 'https://www.youtube.com/watch?v='.$m[1];
                $text = 'Watch the video on YouTube';
            } elseif ($src !== '' && preg_match('~^https?://~i', $src)) {
                $href = $src;
                $text = 'Open the embedded content';
            } else {
                $f->parentNode?->removeChild($f);

                continue;
            }
            $a->setAttribute('href', $href);
            $a->appendChild($q->doc->createTextNode($text));
            $p = $q->doc->createElement('p');
            $p->appendChild($a);
            $this->embeds[] = $href;
            // the link goes in a paragraph of its own, after the paragraph the video was in (a paragraph cannot hold another one)
            $parent = $f->parentNode;
            if ($parent instanceof DOMElement && strtolower($parent->tagName) === 'p' && $parent->parentNode) {
                $parent->parentNode->insertBefore($p, $parent->nextSibling);
                $parent->removeChild($f);
            } else {
                $parent?->replaceChild($p, $f);
            }
        }
    }

    /** <figure><img><figcaption>Caption</figcaption></figure> -> <p><img>Caption</p>. */
    private function figures(OldPage $q, DOMElement $box): void
    {
        foreach ($q->all('figure', $box) as $fig) {
            $img = $q->one('img', $fig);
            $caption = trim($q->text($q->one('figcaption, .wp-caption-text', $fig)));
            $p = $q->doc->createElement('p');
            if ($img) {
                $p->appendChild($img->cloneNode(true));
                if ($caption !== '') {
                    $p->appendChild($q->doc->createTextNode($caption));
                }
            } elseif ($caption !== '') {
                $p->appendChild($q->doc->createTextNode($caption));
            }
            $fig->parentNode?->replaceChild($p, $fig);
        }
        // the old editor's caption box that is not a figure
        foreach ($q->all('div.wp-caption', $box) as $div) {
            $img = $q->one('img', $div);
            $caption = trim($q->text($q->one('.wp-caption-text', $div)));
            $p = $q->doc->createElement('p');
            if ($img) {
                $p->appendChild($img->cloneNode(true));
            }
            if ($caption !== '') {
                $p->appendChild($q->doc->createTextNode($caption));
            }
            $div->parentNode?->replaceChild($p, $div);
        }
    }

    /** Each picture keeps only its address (the real one, not the lazy-loading placeholder), alt text and size; a link to the same picture is dropped. */
    private function images(OldPage $q, DOMElement $box): void
    {
        foreach ($q->all('img', $box) as $img) {
            $src = $img->getAttribute('data-src-img') ?: $img->getAttribute('data-src') ?: $img->getAttribute('data-lazy-src') ?: $img->getAttribute('src');
            if ($src === '' || str_starts_with($src, 'data:')) {
                $img->parentNode?->removeChild($img);

                continue;
            }
            $alt = $img->getAttribute('alt');
            $w = $img->getAttribute('width');
            $h = $img->getAttribute('height');
            foreach (iterator_to_array($img->attributes) as $a) {
                $img->removeAttribute($a->name);
            }
            $img->setAttribute('src', preg_replace('/\.webp$/i', '', html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? $src);
            $img->setAttribute('alt', $alt);
            if (ctype_digit($w) && ctype_digit($h) && (int) $w > 0 && (int) $h > 0) {
                $img->setAttribute('width', $w);
                $img->setAttribute('height', $h);
            }
            // <a href="photo.jpg"><img></a>: the link only opens the picture itself
            $a = $img->parentNode;
            if ($a instanceof DOMElement && strtolower($a->tagName) === 'a' && preg_match('~\.(?:jpe?g|png|gif|webp|avif)(?:\?.*)?$~i', $a->getAttribute('href')) && trim($a->textContent) === '') {
                $a->parentNode?->replaceChild($img, $a);
            }
        }
    }

    private function attributes(DOMElement $el, string $tag): void
    {
        $keep = match ($tag) {
            'a' => ['href'],
            'img' => ['src', 'alt', 'width', 'height'],
            'td', 'th' => ['colspan', 'rowspan', 'scope'],
            default => [],
        };
        $href = $tag === 'a' ? $el->getAttribute('href') : null;
        foreach (iterator_to_array($el->attributes) as $a) {
            if (! in_array($a->name, $keep, true)) {
                $el->removeAttribute($a->name);
            }
        }
        if ($tag === 'a') {
            $path = $href !== null ? HtmlCleaner::path($href) : null;
            if ($path === null || ($path !== '/' && trim($el->textContent) === '' && ! $el->getElementsByTagName('img')->length)) {
                $this->unwrap($el);

                return;
            }
            $el->setAttribute('href', $path);
            if (HtmlCleaner::isInternal($path)) {
                $this->internalLinks[] = $path;
            } else {
                $el->setAttribute('rel', 'noopener');
                $this->externalLinks[] = $path;
            }
        }
    }

    private function rename(DOMElement $el, string $to): DOMElement
    {
        $new = $el->ownerDocument->createElement($to);
        while ($el->firstChild) {
            $new->appendChild($el->firstChild);
        }
        $el->parentNode?->replaceChild($new, $el);

        return $new;
    }

    private function unwrap(DOMElement $el): void
    {
        $parent = $el->parentNode;
        while ($el->firstChild) {
            $parent->insertBefore($el->firstChild, $el);
        }
        $parent->removeChild($el);
    }

    /** Text, links and pictures that sit between the blocks go in a paragraph (the editor has no place for them outside one). */
    private function wrapLoose(DOMDocument $d, DOMElement $box): void
    {
        $p = null;
        foreach (iterator_to_array($box->childNodes) as $n) {
            $isInline = ($n instanceof DOMText && trim($n->textContent) !== '') || ($n instanceof DOMElement && in_array(strtolower($n->tagName), self::INLINE, true));
            if ($n instanceof DOMText && trim($n->textContent) === '') {
                if ($p) {
                    $p->appendChild($n);   // a space inside a run of text
                }

                continue;
            }
            if ($isInline) {
                if (! $p) {
                    $p = $d->createElement('p');
                    $box->insertBefore($p, $n);
                }
                $p->appendChild($n);
            } else {
                $p = null;
            }
        }
    }

    /** Paragraphs and headings with nothing in them are removed. */
    private function prune(OldPage $q, DOMElement $box): void
    {
        foreach (array_reverse($q->all('p, h2, h3, h4, li, blockquote, ul, ol', $box)) as $x) {
            $empty = trim(str_replace("\u{00A0}", ' ', $x->textContent)) === '' && ! $x->getElementsByTagName('img')->length;
            if ($empty && $x->parentNode) {
                $x->parentNode->removeChild($x);
            }
        }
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
