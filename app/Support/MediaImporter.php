<?php

namespace App\Support;

use Awcodes\Curator\Models\Media;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Registers files that already sit on the public disk in the media library. */
class MediaImporter
{
    /** @var array<string, Media> what each path of this run resolved to (a copy that was dropped must still resolve for the next caller) */
    private static array $seen = [];

    /** Forgets what this run has resolved (tests, and anything that empties the library while it runs). */
    public static function reset(): void
    {
        self::$seen = [];
    }

    /**
     * Returns the library entry for a file path on the public disk, creating it the first time.
     * A picture that is already in the library (same content, whatever its name or folder) is not added again: the
     * existing entry is returned. With `$dropCopy` the file that was just brought in is deleted then, as nothing else uses it.
     */
    public static function fromPath(?string $path, ?string $text = null, bool $dropCopy = false, ?string $sourceUrl = null): ?Media
    {
        if (! $path) {
            return null;
        }
        if (isset(self::$seen[$path])) {
            return self::$seen[$path];
        }
        if ($existing = Media::where('disk', 'public')->where('path', $path)->first()) {
            return self::$seen[$path] = $existing;
        }
        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            return null;
        }

        $hash = sha1_file($disk->path($path));
        $same = Media::where('content_hash', $hash)->where('path', '!=', $path)->get()->first(fn ($m) => Storage::disk($m->disk ?: 'public')->exists($m->path));
        if ($same) {
            if ($dropCopy) {
                $disk->delete($path);
            }

            return self::$seen[$path] = $same;
        }

        $info = pathinfo($path);
        $abs = $disk->path($path);
        $isImage = in_array(strtolower($info['extension'] ?? ''), ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg'], true);
        $size = ($isImage && strtolower($info['extension']) !== 'svg') ? @getimagesize($abs) : false;
        $text = trim((string) $text) ?: Str::of($info['filename'])->replace(['-', '_'], ' ')->squish()->title()->toString();

        return self::$seen[$path] = Media::unguarded(fn () => Media::create([
            'content_hash' => $hash,
            'source_url' => $sourceUrl,
            'disk' => 'public',
            'directory' => $info['dirname'] === '.' ? null : $info['dirname'],
            'visibility' => 'public',
            'name' => $info['filename'],
            'path' => $path,
            'ext' => $info['extension'] ?? '',
            'type' => $disk->mimeType($path) ?: 'application/octet-stream',
            'size' => $disk->size($path),
            'width' => $size[0] ?? null,
            'height' => $size[1] ?? null,
            'alt' => $text,
            'title' => $text,
            'caption' => $text,
        ]));
    }
}
