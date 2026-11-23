<?php

namespace App\Support\TripImport;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Symfony\Component\CssSelector\CssSelectorConverter;

/**
 * A page of the old WordPress site, read with CSS selectors. Scripts, styles and icons are taken out first
 * (the text of the scripts is kept: the elevation chart's data is inside one of them).
 */
final class OldPage
{
    public DOMDocument $doc;

    private DOMXPath $xp;

    private CssSelectorConverter $css;

    /** The text of all the scripts of the page. */
    public string $scriptText = '';

    public function __construct(string $html)
    {
        $this->doc = new DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        // the xml line makes libxml read the page as UTF-8 (without it every accented letter would break)
        $this->doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $this->xp = new DOMXPath($this->doc);
        $this->css = new CssSelectorConverter(true);

        $scripts = [];
        foreach (iterator_to_array($this->xp->query('//script')) as $s) {
            $scripts[] = $s->textContent;
        }
        $this->scriptText = implode(' ', $scripts);
        foreach (iterator_to_array($this->xp->query('//script|//style|//svg|//noscript')) as $n) {
            $n->parentNode?->removeChild($n);
        }
    }

    /** @return list<DOMElement> the elements inside `$ctx` (or the page) that match the CSS selector, in page order */
    public function all(string $selector, ?DOMNode $ctx = null): array
    {
        $xpath = $this->css->toXPath($selector, $ctx ? 'descendant::' : '//');
        $out = [];
        foreach ($this->xp->query($xpath, $ctx) ?: [] as $n) {
            if ($n instanceof DOMElement) {
                $out[] = $n;
            }
        }

        return $out;
    }

    public function one(string $selector, ?DOMNode $ctx = null): ?DOMElement
    {
        return $this->all($selector, $ctx)[0] ?? null;
    }

    /** The text of an element with the spaces tidied: each piece of text is separated from the next by one space. */
    public function text(?DOMNode $n): string
    {
        if (! $n) {
            return '';
        }
        $parts = [];
        foreach ($this->xp->query('.//text()', $n) ?: [] as $t) {
            $s = trim(preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $t->nodeValue)) ?? '');
            if ($s !== '') {
                $parts[] = $s;
            }
        }
        if ($n->nodeType === XML_TEXT_NODE) {
            return trim(preg_replace('/\s+/u', ' ', (string) $n->nodeValue) ?? '');
        }

        return trim(implode(' ', $parts));
    }

    public function meta(string $name): ?string
    {
        foreach ([['property', $name], ['name', $name]] as [$attr, $val]) {
            $n = $this->xp->query('//meta[@'.$attr.'="'.$val.'"]')->item(0);
            if ($n instanceof DOMElement && $n->getAttribute('content') !== '') {
                return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', html_entity_decode($n->getAttribute('content'), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
            }
        }

        return null;
    }

    /** The first element after `$n` (anywhere later in the page) that has the class. */
    public function nextWithClass(DOMNode $n, string $class): ?DOMElement
    {
        $r = $this->xp->query("following::*[contains(concat(' ',normalize-space(@class),' '),' {$class} ')][1]", $n)->item(0);

        return $r instanceof DOMElement ? $r : null;
    }

    public function nextSibling(DOMNode $n, string $tag): ?DOMElement
    {
        $r = $this->xp->query("following-sibling::{$tag}[1]", $n)->item(0);

        return $r instanceof DOMElement ? $r : null;
    }

    /** `outerHTML` of a node. */
    public function html(DOMNode $n): string
    {
        return (string) $this->doc->saveHTML($n);
    }
}
