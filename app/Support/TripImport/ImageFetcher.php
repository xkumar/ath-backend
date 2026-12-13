<?php

namespace App\Support\TripImport;

use App\Support\MediaImporter;
use App\Support\OriginalName;
use Awcodes\Curator\Models\Media;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Brings the pictures (and the map PDF) of an old-site page into the media library, once.
 * A picture that is already in the library is not downloaded again: it is found by the address it came from, by the
 * place it would be stored (the same year/month folder and name it had on the old site), and, after a download, by its content.
 */
final class ImageFetcher
{
    /** @var array<string, Media|null> */
    private array $memo = [];

    public int $reused = 0;

    public int $downloaded = 0;

    /** @var list<string> the addresses that could not be brought in */
    public array $failed = [];

    private const EXT = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'pdf'];

    /** Folder and name the old site's address gets here, the name unchanged: "/uploads/2023/05/My_Photo.JPG" -> "2023/05/My_Photo.JPG". */
    public static function targetPath(string $url): ?string
    {
        $file = OriginalName::fromUrl($url);
        if ($file === null || ! in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), self::EXT, true)) {
            return null;
        }
        $folder = preg_match('~/uploads/(\d{4})/(\d{2})/~', $url, $m) ? "{$m[1]}/{$m[2]}" : now()->format('Y/m');

        return "{$folder}/{$file}";
    }

    /** Only the old site's own pictures are downloaded. */
    public static function allowed(string $url): bool
    {
        return (bool) preg_match('~^https?://(?:[a-z0-9-]+\.)*acethehimalaya\.com(?::\d+)?/~i', $url);
    }

    /** Request options that also refuse a redirect which leads away from the old site. */
    public static function redirects(): array
    {
        return ['allow_redirects' => ['max' => 3, 'on_redirect' => function ($request, $response, $uri): void {
            if (! self::allowed((string) $uri)) {
                throw new \RuntimeException('Redirected away from the old site.');
            }
        }]];
    }

    /** The library entry for a picture address of the old site (downloaded only if it is not in the library yet); null when there is none. */
    public function media(?string $ref, ?string $alt = null): ?Media
    {
        $ref = trim((string) $ref);
        if ($ref === '' || str_starts_with($ref, 'data:')) {
            return null;
        }
        $ref = html_entity_decode(strtok($ref, '?#') ?: $ref, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (str_starts_with($ref, '//')) {
            $ref = 'https:'.$ref;
        } elseif (str_starts_with($ref, '/')) {
            $ref = 'https://www.acethehimalaya.com'.$ref;
        }
        // the old site's pictures also appear under its staging address: the same file is on the live site
        if (! self::allowed($ref) && preg_match('~^https?://[^/]+(/wp-content/uploads/.+)$~i', $ref, $m)) {
            $ref = 'https://www.acethehimalaya.com'.$m[1];
        }
        if (array_key_exists($ref, $this->memo)) {
            return $this->memo[$ref];
        }

        // the original of a resized picture ("photo-300x200.jpg" -> "photo.jpg") first, then the address itself
        $original = preg_replace('/-\d+x\d+(\.\w+)$/', '$1', $ref);
        $found = null;
        foreach (array_unique([$original, $ref]) as $url) {
            if ($found = $this->have($url, $alt) ?? $this->download($url, $alt)) {
                break;
            }
        }
        if (! $found) {
            $this->failed[] = $ref;
        }

        return $this->memo[$ref] = $found;
    }

    /** The picture when the library already has it (by address, or by the folder and name it would be stored under). */
    private function have(string $url, ?string $alt): ?Media
    {
        $m = Media::where('source_url', $url)->first();
        if (! $m && ($target = self::targetPath($url))) {
            $m = Media::where('disk', 'public')->where('path', $target)->first();
            if (! $m && Storage::disk('public')->exists($target)) {
                $m = MediaImporter::fromPath($target, $alt, false, $url);   // the file is here, only the library entry is missing
            }
        }
        if (! $m || ! Storage::disk($m->disk ?: 'public')->exists($m->path)) {
            return null;
        }
        $this->remember($m, $url);
        $this->reused++;

        return $m;
    }

    private function download(string $url, ?string $alt): ?Media
    {
        $target = self::targetPath($url);
        if (! $target || ! self::allowed($url)) {
            return null;
        }
        try {
            $res = Http::timeout(60)->withUserAgent('Mozilla/5.0 (Ace the Himalaya trip import)')->withOptions(self::redirects())->get($url);
        } catch (\Throwable) {
            return null;
        }
        $body = $res->successful() ? $res->body() : '';
        if ($body === '' || strlen($body) > 25 * 1024 * 1024) {
            return null;
        }
        $ext = strtolower(pathinfo($target, PATHINFO_EXTENSION));
        if ($ext === 'pdf' ? ! str_starts_with($body, '%PDF') : @getimagesizefromstring($body) === false) {
            return null;   // an error page or something that is not a picture
        }

        $disk = Storage::disk('public');
        $info = pathinfo($target);
        $n = 0;
        do {
            $rel = $info['dirname'].'/'.$info['filename'].($n ? "-{$n}" : '').'.'.$info['extension'];
            $taken = $disk->exists($rel);
            if ($taken && sha1_file($disk->path($rel)) === sha1($body)) {
                break;   // the very same file is already there
            }
            $n++;
        } while ($taken);
        if (! $taken) {
            $disk->put($rel, $body);
        }

        // the library gives back an entry that already has this content (and removes the copy), or creates one
        $m = MediaImporter::fromPath($rel, $alt, true, $url);
        if (! $m) {
            return null;
        }
        $this->remember($m, $url);
        $m->wasRecentlyCreated ? $this->downloaded++ : $this->reused++;   // the library may already have had this very picture under another name

        return $m;
    }

    private function remember(Media $m, string $url): void
    {
        if (blank($m->source_url)) {
            $m->forceFill(['source_url' => $url])->saveQuietly();
        }
    }
}
