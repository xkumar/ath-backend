<?php

namespace App\Support;

/** The months a trip is best in: stored as month numbers (1-12), shown as ranges, e.g. "Mar – Apr, Sep – Oct". */
class BestSeason
{
    public const SHORT = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Aug', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec'];

    public const FULL = [1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April', 5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August', 9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'];

    /** @param  array<int|string>|null  $months */
    public static function format(?array $months): ?string
    {
        $set = collect($months ?? [])->map(fn ($m) => (int) $m)->filter(fn ($m) => $m >= 1 && $m <= 12)->unique()->sort()->values();
        if ($set->isEmpty()) {
            return null;
        }
        if ($set->count() === 12) {
            return 'All year';
        }
        $has = fn (int $m) => $set->contains($m);
        $prev = fn (int $m) => $m === 1 ? 12 : $m - 1;
        $next = fn (int $m) => $m === 12 ? 1 : $m + 1;

        $parts = [];
        // a range starts at a month whose previous month is not chosen (December to January counts as consecutive)
        foreach ($set->filter(fn ($m) => ! $has($prev($m)))->all() as $start) {
            $end = $start;
            while ($has($next($end))) {
                $end = $next($end);
            }
            $parts[] = $start === $end ? self::SHORT[$start] : self::SHORT[$start].' – '.self::SHORT[$end];
        }

        return implode(', ', $parts);
    }

    /** Reads free text such as "Mar-May, Sep-Nov" or "March, April" into month numbers. */
    public static function parse(?string $text): array
    {
        if (! $text) {
            return [];
        }
        $find = function (string $word): ?int {
            $w = strtolower(substr(trim($word), 0, 3));
            foreach (self::SHORT as $n => $s) {
                if (strtolower($s) === $w) {
                    return $n;
                }
            }

            return null;
        };
        $months = [];
        foreach (preg_split('/[,;\/&]+|\band\b/i', $text) as $chunk) {
            $bits = preg_split('/\s*(?:-|–|—|to)\s*/i', trim($chunk));
            $a = $find($bits[0] ?? '');
            $b = isset($bits[1]) ? $find($bits[1]) : $a;
            if ($a === null || $b === null) {
                continue;
            }
            for ($m = $a; ; $m = $m === 12 ? 1 : $m + 1) {
                $months[] = $m;
                if ($m === $b) {
                    break;
                }
            }
        }

        return array_values(array_unique($months));
    }
}
