<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/**
 * Cleans an uploaded SVG so it can be placed straight into the page: only drawing shapes and their presentation
 * attributes are kept. Scripts, event handlers, links, images, styles and anything else are removed (an SVG can carry code).
 */
class SvgSanitizer
{
    private const ELEMENTS = ['svg', 'g', 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon', 'defs', 'lineargradient', 'radialgradient', 'stop', 'clippath', 'mask', 'title'];

    private const ATTRIBUTES = ['d', 'cx', 'cy', 'r', 'rx', 'ry', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'width', 'height', 'points', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit',
        'stroke-dasharray', 'stroke-dashoffset', 'fill-rule', 'clip-rule', 'opacity', 'fill-opacity', 'stroke-opacity', 'transform', 'id', 'offset', 'stop-color', 'stop-opacity', 'gradientunits', 'gradienttransform',
        'clip-path', 'mask', 'fx', 'fy', 'viewbox', 'class'];

    /** @return array{view_box: string, body: string} */
    public static function clean(string $svg): array
    {
        $svg = trim($svg);
        if ($svg === '' || strlen($svg) > 60000) {
            throw ValidationException::withMessages(['svg' => 'Paste or upload an SVG (up to 60 KB).']);
        }
        $doc = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $ok = $doc->loadXML($svg, LIBXML_NONET | LIBXML_NOBLANKS);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $root = $ok ? $doc->documentElement : null;
        if (! $root || strtolower($root->localName) !== 'svg') {
            throw ValidationException::withMessages(['svg' => 'This is not a valid SVG file.']);
        }
        $viewBox = trim((string) $root->getAttribute('viewBox'));
        if ($viewBox === '' && $root->getAttribute('width') && $root->getAttribute('height')) {
            $viewBox = '0 0 '.(float) $root->getAttribute('width').' '.(float) $root->getAttribute('height');
        }
        if (! preg_match('/^-?[\d.]+[ ,]+-?[\d.]+[ ,]+[\d.]+[ ,]+[\d.]+$/', $viewBox)) {
            throw ValidationException::withMessages(['svg' => 'The SVG needs a viewBox, for example viewBox="0 0 24 24".']);
        }

        self::strip($root);
        $body = '';
        foreach ($root->childNodes as $child) {
            $body .= $doc->saveXML($child);
        }
        $body = preg_replace('/\sxmlns(:\w+)?="[^"]*"/', '', $body);
        if (trim(strip_tags($body, '<path><circle><ellipse><rect><line><polyline><polygon>')) === '' && ! preg_match('/<(path|circle|ellipse|rect|line|polyline|polygon)\b/i', $body)) {
            throw ValidationException::withMessages(['svg' => 'The SVG has no drawing in it.']);
        }

        return ['view_box' => preg_replace('/[ ,]+/', ' ', $viewBox), 'body' => trim(preg_replace('/\s*\n\s*/', '', $body))];
    }

    private static function strip(\DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof \DOMElement) {
                if (! in_array(strtolower($child->localName), self::ELEMENTS, true)) {
                    $node->removeChild($child);

                    continue;
                }
                foreach (iterator_to_array($child->attributes) as $attr) {
                    $name = strtolower($attr->name);
                    // a value may only point inside the drawing: url(#id)
                    $bad = preg_match('/javascript:|data:|expression\(|url\(\s*[\'"]?(?!#)/i', $attr->value);
                    if (! in_array($name, self::ATTRIBUTES, true) || $bad) {
                        $child->removeAttributeNode($attr);
                    }
                }
                self::strip($child);
            } elseif (! $child instanceof \DOMText) {
                $node->removeChild($child);   // comments, processing instructions, CDATA
            }
        }
    }
}
