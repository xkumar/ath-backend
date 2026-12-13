<?php

namespace App\Support;

use App\Support\TripImport\ImageFetcher;
use Awcodes\Curator\Facades\Curator;
use Awcodes\Curator\Models\Media;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use SimpleXMLElement;
use XMLReader;

/**
 * Brings the media of the old WordPress site into the library, from its export file (Tools > Export > Media, an .xml file).
 * Each file is downloaded from its address in the export and stored under its own name in a folder for the year and month it
 * was uploaded (2021/03/Photo.jpg), with its title, alt text, caption and description. A file that is already in the library (same
 * address, same place, or the same picture under another name) is left alone.
 */
class WordPressMediaImport
{
    /** The kinds of file that are brought in; anything else in an export is refused. */
    private const EXT = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg', 'pdf', 'mp4', 'webm', 'mov', 'mp3'];

    /** @return array{items: list<array<string, mixed>>, found: int, existing: int} what the export holds, and what of it is new */
    public static function plan(string $xmlPath): array
    {
        $items = [];
        $found = 0;
        $existing = 0;
        $urls = Media::whereNotNull('source_url')->pluck('source_url')->flip();
        $paths = Media::where('disk', 'public')->pluck('path')->flip();

        foreach (self::attachments($xmlPath) as $a) {
            $found++;
            if (isset($urls[$a['url']]) || isset($paths[$a['path']])) {
                $existing++;

                continue;
            }
            $items[] = $a;
        }

        return ['items' => $items, 'found' => $found, 'existing' => $existing];
    }

    /** @return \Generator<int, array{url: string, path: string, title: string, alt: string, caption: string, description: string, date: ?string}> */
    public static function attachments(string $xmlPath): \Generator
    {
        $r = new XMLReader;
        if (! @$r->open($xmlPath, null, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT)) {
            throw new RuntimeException('That file could not be read. Upload the .xml file that WordPress made with Tools > Export.');
        }
        $seen = false;
        while ($r->read()) {
            if ($r->nodeType !== XMLReader::ELEMENT || $r->name !== 'item') {
                continue;
            }
            $seen = true;
            $x = @simplexml_load_string($r->readOuterXml());
            if (! $x instanceof SimpleXMLElement) {
                continue;
            }
            $wp = $x->children('http://wordpress.org/export/1.2/');
            if ((string) $wp->post_type !== 'attachment' || ! ($url = trim((string) $wp->attachment_url)) || ! ($file = OriginalName::fromUrl($url))) {
                continue;
            }
            $meta = [];
            foreach ($wp->postmeta as $m) {
                $meta[(string) $m->meta_key] = (string) $m->meta_value;
            }
            $date = trim((string) $wp->post_date) ?: null;

            yield [
                'url' => $url,
                'path' => self::folder($meta['_wp_attached_file'] ?? '', $date).'/'.$file,
                'title' => trim((string) $x->title),
                'alt' => trim($meta['_wp_attachment_image_alt'] ?? ''),
                'caption' => trim(strip_tags((string) $x->children('http://wordpress.org/export/1.2/excerpt/')->encoded)),
                'description' => trim(strip_tags((string) $x->children('http://purl.org/rss/1.0/modules/content/')->encoded)),
                'date' => $date,
            ];
        }
        $r->close();
        if (! $seen) {
            throw new RuntimeException('That does not look like a WordPress export file. Upload the .xml file that WordPress made with Tools > Export.');
        }
    }

    /** The year/month folder: the one WordPress stored the file in, else the month of the upload date, else this month. */
    public static function folder(string $attachedFile, ?string $date): string
    {
        if (preg_match('#^(\d{4})/(\d{2})/#', $attachedFile, $m)) {
            return $m[1].'/'.$m[2];
        }
        if ($date && ($t = strtotime($date))) {
            return date('Y/m', $t);
        }

        return now()->format('Y/m');
    }

    /**
     * Downloads a batch of files at the same time and saves each in the library.
     *
     * @param  list<array<string, mixed>>  $batch
     * @return array{added: int, existing: int, failed: int, errors: list<string>}
     */
    public static function run(array $batch): array
    {
        $out = ['added' => 0, 'existing' => 0, 'failed' => 0, 'errors' => []];
        // only files of the old site are asked for, whatever the uploaded export says
        $wanted = array_filter($batch, fn ($a) => ImageFetcher::allowed($a['url']) && in_array(self::extension($a['path']), self::EXT, true));
        $responses = Http::pool(fn ($pool) => array_map(
            fn ($a) => $pool->as($a['url'])->timeout(90)->withUserAgent('Mozilla/5.0 (Ace the Himalaya media import)')->withOptions(ImageFetcher::redirects())->get($a['url']),
            $wanted,
        ));

        foreach ($batch as $a) {
            $res = $responses[$a['url']] ?? null;
            $bytes = $res instanceof Response && $res->successful() ? self::checked(self::extension($a['path']), $res->body()) : null;
            if ($bytes === null) {
                $out['failed']++;
                $out['errors'][] = $a['url'];

                continue;
            }
            [$kind] = self::store($a, $bytes);
            $out[$kind]++;
        }

        return $out;
    }

    private static function extension(string $path): string
    {
        return strtolower(pathinfo($path, PATHINFO_EXTENSION));
    }

    /** The bytes to save: null when they are not what the name says (an error page, say). An SVG comes back without scripts. */
    private static function checked(string $ext, string $bytes): ?string
    {
        if ($bytes === '') {
            return null;
        }

        return match (true) {
            $ext === 'svg' => Curator::sanitizeSvg($bytes) ?: null,
            $ext === 'pdf' => str_starts_with($bytes, '%PDF') ? $bytes : null,
            in_array($ext, ['mp4', 'webm', 'mov', 'mp3'], true) => str_starts_with((string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes), 'text/') ? null : $bytes,
            default => @getimagesizefromstring($bytes) === false ? null : $bytes,
        };
    }

    /** @return array{0: 'added'|'existing', 1: Media} */
    public static function store(array $a, string $bytes): array
    {
        $disk = Storage::disk('public');
        $path = $a['path'];
        $hash = sha1($bytes);

        // the same picture is already in the library, whatever its name or folder
        if ($same = Media::where('content_hash', $hash)->first()) {
            if (! $same->source_url) {
                $same->update(['source_url' => $a['url']]);
            }

            return ['existing', $same];
        }
        // the name is taken by a different file: add a number
        for ($n = 1; $disk->exists($path) && sha1_file($disk->path($path)) !== $hash; $n++) {
            $path = preg_replace('#(\.[^./]+)?$#', '-'.$n.'$1', $a['path'], 1);
        }
        $disk->put($path, $bytes, 'public');

        $media = MediaImporter::fromPath($path, $a['alt'] ?: $a['title'], true, $a['url']);
        $media->forceFill(array_filter([
            'title' => $a['title'] ?: null,
            'alt' => $a['alt'] ?: ($a['title'] ?: null),
            'caption' => $a['caption'] ?: null,
            'description' => $a['description'] ?: null,
        ]))->save();
        if ($a['date'] && ($t = strtotime($a['date']))) {
            $media->forceFill(['created_at' => date('Y-m-d H:i:s', $t)])->saveQuietly();
        }

        return ['added', $media];
    }
}
