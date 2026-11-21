<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An old address that sends visitors (and search engines) to a new one. The website looks the rules up before it renders a page.
 * "From" ends in * for a whole group (/category/* to /blog/*: the part matched by the star is carried over to a * in "to").
 */
class Redirect extends Model
{
    public const TYPES = [301 => '301 Permanent', 302 => '302 Temporary', 410 => '410 Gone'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'status_code' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $m) {
            $m->from_path = self::normalize($m->from_path, true);
            $m->to_path = (int) $m->status_code === 410 ? '' : self::normalize((string) $m->to_path);
        });
    }

    /**
     * One spelling for an address: leading slash, no query or #part, no double slashes and a closing slash (the site uses them),
     * except for files and for a rule ending in a star. A "from" is lower case, because visitors do not mind the case. Full web addresses are kept.
     */
    public static function normalize(?string $path, bool $from = false): string
    {
        $p = trim((string) $path);
        if (! $from && preg_match('#^https?://#i', $p)) {
            return $p;
        }
        $p = preg_replace('#^https?://[^/]+#i', '', $p);   // a full address of this site: keep its path
        $p = '/'.ltrim((string) preg_split('/[?#]/', $p)[0], '/');
        $p = preg_replace('#/{2,}#', '/', $p);
        $last = basename($p);
        if (! str_ends_with($p, '*') && ! str_ends_with($p, '/') && ! str_contains($last, '.')) {
            $p .= '/';
        }

        return $from ? mb_strtolower($p) : $p;
    }

    /** Would sending $from to $to run in a circle (A to B to A), following the plain rules? */
    public static function wouldLoop(string $from, ?string $to, ?int $ignoreId = null): bool
    {
        $from = self::normalize($from, true);
        $seen = [];
        $next = $to ? self::normalize($to, true) : null;
        for ($i = 0; $next && $i < 15; $i++) {
            if ($next === $from) {
                return true;
            }
            if (isset($seen[$next])) {
                return false;
            }
            $seen[$next] = true;
            $next = self::where('from_path', $next)->where('is_active', true)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->where('status_code', '!=', 410)->value('to_path');
            $next = $next ? self::normalize($next, true) : null;
        }

        return false;
    }

    /**
     * An address has moved (its slug was changed): the old address now goes to the new one for good. A rule that sent
     * somebody to the old address is pointed at the new one, so there is no chain, and a rule that sent the new address away is removed.
     */
    public static function moved(string $from, string $to): void
    {
        $from = self::normalize($from, true);
        $toKey = self::normalize($to, true);
        if ($from === $toKey) {
            return;
        }
        self::where('from_path', $toKey)->delete();
        self::where('to_path', self::normalize($from))->update(['to_path' => self::normalize($to)]);
        self::updateOrCreate(['from_path' => $from], ['to_path' => self::normalize($to), 'status_code' => 301, 'is_active' => true, 'note' => 'Created automatically when the address changed']);
    }
}
