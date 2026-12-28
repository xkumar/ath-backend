<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Prepares a blog post's rich text for the page: ids on the headings (for the table of contents), wide tables in a scroller, and the reading time. */
class PostBody
{
    /** Reading time in minutes (200 words a minute). */
    public static function minutes(?string $html): int
    {
        return max(1, (int) ceil(str_word_count(strip_tags((string) $html)) / 200));
    }

    /**
     * The text for the editor: a picture and its caption that sit loose between the paragraphs (<img>Caption, as the importer saves them) are
     * put in a paragraph of their own (<p><img>Caption</p>), which is how the editor keeps them. A loose picture and caption cannot be edited:
     * the editor has no place for text outside a paragraph, so the caption could not be clicked.
     */
    public static function forEditor(?string $html): ?string
    {
        if ($html === null || trim($html) === '' || ! str_contains($html, '<img')) {
            return $html;
        }
        $doc = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8" ?><div id="__post">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $root = $doc->getElementById('__post');
        if (! $root) {
            return $html;
        }

        $inline = ['a', 'strong', 'b', 'em', 'i', 'u', 's', 'span', 'br', 'code', 'mark', 'sub', 'sup'];
        $p = null;
        $changed = false;
        foreach (iterator_to_array($root->childNodes) as $n) {
            $isImg = $n instanceof \DOMElement && $n->tagName === 'img';
            $isText = $n instanceof \DOMText;
            $isInline = $n instanceof \DOMElement && in_array($n->tagName, $inline, true);
            if ($isText && trim($n->textContent) === '' && ! $p) {
                continue;   // spacing between blocks
            }
            if ($isImg || (($isText || $isInline) && $p)) {
                if ($isImg || ! $p) {
                    $p = $doc->createElement('p');
                    $root->insertBefore($p, $n);
                }
                $p->appendChild($n);
                $changed = true;
            } elseif ($isText) {
                $p = $doc->createElement('p');   // loose text with no picture before it
                $root->insertBefore($p, $n);
                $p->appendChild($n);
                $changed = true;
            } else {
                $p = null;
            }
        }
        if (! $changed) {
            return $html;
        }
        $out = '';
        foreach ($root->childNodes as $c) {
            $out .= $doc->saveHTML($c);
        }

        return $out;
    }

    /** @return array{html:string,toc:list<array{id:string,title:string}>,minutes:int} */
    /**
     * A paragraph that holds nothing but a YouTube link (what the importer leaves of an embedded video: "Watch the video on YouTube", and what an
     * author pastes on a line of its own) becomes a video: the picture of the video with a play button, 16:9 and as wide as the text. The website
     * swaps it for the player when it is clicked (src/components/blog/PostClient.tsx), so nothing of YouTube loads before that, and without
     * scripting it is still a link to the video. The editor cannot keep an <iframe>, so the stored text stays a plain link.
     */
    private static function youtubePlayers(\DOMDocument $doc, \DOMXPath $xp, \DOMNode $root): void
    {
        foreach (iterator_to_array($xp->query('.//p[count(*)=1 and a and not(text()[normalize-space()])]', $root)) as $p) {
            $a = $xp->query('./a', $p)->item(0);
            if (! $a || ! preg_match('~^https?://(?:www\.|m\.)?(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/|live/)|youtu\.be/)([\w-]{11})(?![\w-])~i', trim($a->getAttribute('href')), $m)) {
                continue;
            }
            $id = $m[1];
            $box = $doc->createElement('div');
            $box->setAttribute('class', 'bs-yt');
            $box->setAttribute('data-yt', $id);
            $link = $doc->createElement('a');
            $link->setAttribute('class', 'bs-yt-a');
            $link->setAttribute('href', 'https://www.youtube.com/watch?v='.$id);
            $link->setAttribute('target', '_blank');
            $link->setAttribute('rel', 'noopener');
            $link->setAttribute('aria-label', 'Play the video');
            $img = $doc->createElement('img');
            // the sharp 1280x720 picture; videos that have none (older, low-resolution ones) get the 480x360 one, which the page swaps in (PostVideos)
            $img->setAttribute('src', 'https://i.ytimg.com/vi/'.$id.'/maxresdefault.jpg');
            $img->setAttribute('alt', '');
            $img->setAttribute('width', '1280');
            $img->setAttribute('height', '720');
            $img->setAttribute('loading', 'lazy');
            $img->setAttribute('decoding', 'async');
            $play = $doc->createElement('span');
            $play->setAttribute('class', 'bs-yt-play');
            $play->setAttribute('aria-hidden', 'true');
            $link->appendChild($img);
            $link->appendChild($play);
            $box->appendChild($link);
            $p->parentNode->replaceChild($box, $p);
        }
    }

    public static function prepare(?string $html, bool $videos = false): array
    {
        $html = trim((string) $html);
        $minutes = max(1, (int) ceil(str_word_count(strip_tags($html)) / 200));
        if ($html === '') {
            return ['html' => '', 'toc' => [], 'minutes' => $minutes];
        }

        $doc = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8" ?><div id="__post">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $root = $doc->getElementById('__post');
        $xp = new \DOMXPath($doc);
        $toc = [];
        $used = [];
        foreach ($xp->query('.//h2', $root) as $h) {
            $title = trim(preg_replace('/\s+/', ' ', $h->textContent));
            if ($title === '') {
                continue;
            }
            $id = $h->getAttribute('id') ?: Str::slug($title) ?: 'section';
            $base = $id;
            for ($n = 2; isset($used[$id]); $n++) {
                $id = $base.'-'.$n;
            }
            $used[$id] = true;
            $h->setAttribute('id', $id);
            $toc[] = ['id' => $id, 'title' => $title];
        }
        if ($videos) {
            self::youtubePlayers($doc, $xp, $root);
        }
        foreach ($xp->query('.//table[not(.//th) and not(.//thead)]', $root) as $t) {   // a table whose first row is only bold cells gets a real header row
            $first = $xp->query('.//tr[1]', $t)->item(0);
            if (! $first) {
                continue;
            }
            $cells = $xp->query('./td', $first);
            $bold = $cells->length > 0;
            foreach ($cells as $c) {
                $bold = $bold && $xp->query('./strong|./b', $c)->length === 1 && trim($c->textContent) === trim($xp->query('./strong|./b', $c)->item(0)->textContent);
            }
            if (! $bold) {
                continue;
            }
            $thead = $doc->createElement('thead');
            $tr = $doc->createElement('tr');
            foreach (iterator_to_array($cells) as $c) {
                $th = $doc->createElement('th', $c->textContent);
                $th->setAttribute('scope', 'col');
                $tr->appendChild($th);
            }
            $thead->appendChild($tr);
            $first->parentNode->removeChild($first);
            $t->insertBefore($thead, $t->firstChild);
        }
        // pictures chosen from the media library: their size, alt text and caption come from the library record
        $path = fn (string $src) => preg_match('#^(?:https?://[^/]+)?/storage/(.+)$#', $src, $m) ? urldecode($m[1]) : null;
        $paths = collect(iterator_to_array($xp->query('.//img', $root)))->map(fn ($i) => $path($i->getAttribute('src')))->filter()->unique()->values()->all();
        $library = $paths ? \Awcodes\Curator\Models\Media::whereIn('path', $paths)->get()->keyBy('path') : collect();
        foreach ($xp->query('.//img', $root) as $img) {
            $m = $library[$path($img->getAttribute('src')) ?? ''] ?? null;
            if (! $m) {
                continue;
            }
            if (! $img->getAttribute('width') && $m->width && $m->height) {   // the editor saves no size: without one the picture could not be resized or kept in proportion
                $img->setAttribute('width', (string) $m->width);
                $img->setAttribute('height', (string) $m->height);
            }
            if (trim($img->getAttribute('alt')) === '' && filled($m->alt)) {
                $img->setAttribute('alt', $m->alt);
            }
        }
        // the editor saves a picture with its caption as one paragraph: <p><img>Caption</p>. It becomes a figure with a figcaption.
        foreach (iterator_to_array($xp->query('.//p[count(img)=1 and count(*)=1]', $root)) as $p) {
            $img = $xp->query('./img', $p)->item(0);
            $caption = trim(preg_replace('/\s+/', ' ', str_replace($img->textContent, '', $p->textContent)));
            $rest = '';
            // text that runs on after the caption (a paragraph merged into it in the editor): the caption is the library's own text, the rest stays a paragraph
            $own = $library[$path($img->getAttribute('src')) ?? ''] ?? null;
            // only when the text is stuck straight onto the caption ("...trailThe next paragraph"): a caption typed with a space and going on
            // ("Rewarding moment at Kyanjin Ri during Langtang Valley Trek") is one caption, not a caption and a paragraph
            $raw = ltrim(str_replace($img->textContent, '', $p->textContent));
            foreach (array_filter([$own?->caption, $own?->title, $img->getAttribute('alt')]) as $known) {
                $k = trim($known);
                if (mb_strlen($caption) > mb_strlen($k) && str_starts_with($caption, $k) && str_starts_with($raw, $k) && preg_match('/^[\p{L}\p{N}]/u', mb_substr($raw, mb_strlen($k)))) {
                    $rest = trim(mb_substr($caption, mb_strlen($k)));
                    $caption = $k;
                    break;
                }
            }
            if (mb_strlen($caption) > 240) {
                continue;
            }
            $figure = $doc->createElement('figure');
            $p->parentNode->replaceChild($figure, $p);
            $figure->appendChild($img);
            if ($rest !== '') {
                $more = $doc->createElement('p');
                $more->appendChild($doc->createTextNode($rest));
                $figure->parentNode->insertBefore($more, $figure->nextSibling);
            }
            if ($caption !== '') {
                $cap = $doc->createElement('figcaption');
                $cap->appendChild($doc->createTextNode($caption));
                $figure->appendChild($cap);
            }
        }
        foreach (iterator_to_array($xp->query('.//img', $root)) as $img) {
            $img->removeAttribute('style');   // the editor saves a fixed pixel width and height: the picture keeps its own proportions instead
            $parent = $img->parentNode;
            if ($parent->isSameNode($root)) {   // a picture on its own line becomes a figure; the short text after it is its caption
                $figure = $doc->createElement('figure');
                $parent->replaceChild($figure, $img);
                $figure->appendChild($img);
                $next = $figure->nextSibling;
                if ($next instanceof \DOMText && trim($next->textContent) !== '' && mb_strlen(trim($next->textContent)) <= 240) {
                    $cap = $doc->createElement('figcaption');
                    $cap->appendChild($doc->createTextNode(trim($next->textContent)));
                    $figure->appendChild($cap);
                    $parent->removeChild($next);
                }
            }
        }
        foreach ($xp->query('.//figure[img and not(figcaption)]', $root) as $figure) {   // no caption typed: the library's caption goes below the picture
            $m = $library[$path($xp->query('./img', $figure)->item(0)->getAttribute('src')) ?? ''] ?? null;
            if ($m && filled($m->caption)) {
                $cap = $doc->createElement('figcaption');
                $cap->appendChild($doc->createTextNode(trim($m->caption)));
                $figure->appendChild($cap);
            }
        }
        foreach ($xp->query('.//img', $root) as $img) {   // pictures load late and keep their space
            if (! $img->hasAttribute('loading')) {
                $img->setAttribute('loading', 'lazy');
            }
            // images of the media library are saved with a full address; whichever address it was, they are served from the backend now
            if (preg_match('#^(?:https?://[^/]+)?(/storage/.+)$#', $img->getAttribute('src'), $m)) {
                $img->setAttribute('src', rtrim(config('app.url'), '/').$m[1]);
            }
        }
        foreach ($xp->query('.//a[@href]', $root) as $a) {   // every link of the article opens in a new tab (except links within the page, mail and phone)
            if (preg_match('/^(#|mailto:|tel:)/i', $a->getAttribute('href'))) {
                continue;
            }
            $a->setAttribute('target', '_blank');
            // a link marked "No follow" in the editor keeps that
            $a->setAttribute('rel', in_array('nofollow', preg_split('/\s+/', strtolower($a->getAttribute('rel'))), true) ? 'noopener nofollow' : 'noopener');
        }
        foreach ($xp->query('.//table', $root) as $t) {   // a wide table scrolls inside its own box
            $wrap = $doc->createElement('div');
            $wrap->setAttribute('class', 'bs-table');
            $t->parentNode->replaceChild($wrap, $t);
            $wrap->appendChild($t);
        }

        $out = '';
        foreach ($root->childNodes as $c) {
            $out .= $doc->saveHTML($c);
        }

        return ['html' => $out, 'toc' => $toc, 'minutes' => $minutes];
    }
}
