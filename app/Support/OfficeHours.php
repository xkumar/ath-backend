<?php

namespace App\Support;

/**
 * The head office's opening hours: one row per day (Sunday first, like the Nepali week), set in Site settings > Head office.
 * Everything the site shows about hours (footer line, Contact us page, "open now") is made from this list.
 */
class OfficeHours
{
    public const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    /** What a fresh site starts with. */
    public static function defaults(): array
    {
        return array_map(fn ($d) => ['day' => $d, 'open' => $d !== 'Saturday', 'from' => '10:00', 'to' => '18:00'], self::DAYS);
    }

    /** The seven rows, complete and clean, whatever was saved. @return array<int, array{day: string, open: bool, from: string, to: string}> */
    public static function week(?array $saved): array
    {
        $by = collect($saved ?? [])->keyBy(fn ($r) => $r['day'] ?? '');
        $d = collect(self::defaults())->keyBy('day');

        return array_map(function ($day) use ($by, $d) {
            $r = $by[$day] ?? $d[$day];

            return [
                'day' => $day,
                'open' => (bool) ($r['open'] ?? false),
                'from' => substr((string) ($r['from'] ?? '10:00'), 0, 5),
                'to' => substr((string) ($r['to'] ?? '18:00'), 0, 5),
            ];
        }, self::DAYS);
    }

    /** "10:00 AM" from "10:00". */
    public static function time12(string $hhmm): string
    {
        return date('g:i A', strtotime($hhmm) ?: 0);
    }

    /** A short line for places with little room: "Sunday to Friday, 10:00 AM to 6:00 PM. Closed on Saturday." */
    public static function summary(array $week): ?string
    {
        $groups = [];
        foreach ($week as $r) {
            if (! $r['open']) {
                continue;
            }
            $key = $r['from'].'-'.$r['to'];
            $groups[] = ['key' => $key, 'start' => $r['day'], 'end' => $r['day'], 'from' => $r['from'], 'to' => $r['to']];
        }
        // merge neighbours with the same hours
        $merged = [];
        foreach ($groups as $g) {
            $i = array_key_last($merged);
            if ($i !== null && $merged[$i]['key'] === $g['key'] && array_search($g['start'], self::DAYS) === array_search($merged[$i]['end'], self::DAYS) + 1) {
                $merged[$i]['end'] = $g['end'];
            } else {
                $merged[] = $g;
            }
        }
        if (! $merged) {
            return null;
        }
        $parts = array_map(function ($g) {
            $days = $g['start'] === $g['end'] ? $g['start'] : $g['start'].' to '.$g['end'];

            return $days.', '.self::time12($g['from']).' to '.self::time12($g['to']);
        }, $merged);
        $closed = array_column(array_filter($week, fn ($r) => ! $r['open']), 'day');
        $tail = $closed ? ' Closed on '.self::list($closed).'.' : '';

        return implode('; ', $parts).'.'.$tail;
    }

    /** The week in as few lines as possible: [{days: "Sunday to Friday", time: "10:00 AM to 6:00 PM", open: true, from_day: 0, to_day: 5}, {days: "Saturday", time: "Closed", ...}] */
    public static function groups(array $week): array
    {
        $out = [];
        foreach ($week as $i => $r) {
            $key = $r['open'] ? $r['from'].'-'.$r['to'] : 'closed';
            $last = array_key_last($out);
            if ($last !== null && $out[$last]['key'] === $key) {
                $out[$last]['to_day'] = $i;

                continue;
            }
            $out[] = ['key' => $key, 'open' => $r['open'], 'time' => $r['open'] ? self::time12($r['from']).' to '.self::time12($r['to']) : 'Closed', 'from_day' => $i, 'to_day' => $i];
        }

        return array_map(fn ($g) => [
            'days' => $g['from_day'] === $g['to_day'] ? self::DAYS[$g['from_day']] : self::DAYS[$g['from_day']].' to '.self::DAYS[$g['to_day']],
            'time' => $g['time'], 'open' => $g['open'], 'from_day' => $g['from_day'], 'to_day' => $g['to_day'],
        ], $out);
    }

    /** The summary line plus the optional note, without saying the same thing twice. */
    public static function line(array $week, ?string $note): ?string
    {
        $summary = self::summary($week);
        $note = trim((string) $note);
        if ($note !== '' && ($summary === null || stripos($summary, rtrim($note, '. ')) === false)) {
            $summary = trim(($summary ?? '').' '.$note);
        }

        return $summary ?: null;
    }

    private static function list(array $items): string
    {
        return count($items) > 1 ? implode(', ', array_slice($items, 0, -1)).' and '.end($items) : $items[0];
    }
}
