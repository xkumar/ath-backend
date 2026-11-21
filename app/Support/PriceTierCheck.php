<?php

namespace App\Support;

/**
 * "Price per person by group size" must cover group sizes without overlap or holes, otherwise a booking for some group size
 * finds two prices or none. Rules: From is 1 or more; To is not below From; the rows, taken in order of From, follow one another
 * (each row starts one person after the one before ends); and only the last row may have no upper limit.
 */
class PriceTierCheck
{
    /** @param iterable<array{min_pax?:mixed,max_pax?:mixed}> $rows  @return string|null what is wrong, in plain words, or null when the rows are fine */
    public static function problem(iterable $rows): ?string
    {
        $tiers = [];
        foreach ($rows as $r) {
            $from = ($r['min_pax'] ?? '') === '' || ($r['min_pax'] ?? null) === null ? null : (int) $r['min_pax'];
            $to = ($r['max_pax'] ?? '') === '' || ($r['max_pax'] ?? null) === null ? null : (int) $r['max_pax'];
            if ($from === null) {
                continue;   // the "From" field itself says it is required
            }
            if ($from < 1) {
                return 'The group size in "From" must be 1 or more.';
            }
            if ($to !== null && $to < $from) {
                return 'In the row starting at '.$from.', "To" ('.$to.') is lower than "From". "To" must be the same or higher.';
            }
            $tiers[] = [$from, $to];
        }
        usort($tiers, fn ($a, $b) => $a[0] <=> $b[0]);

        for ($i = 1, $n = count($tiers); $i < $n; $i++) {
            [$pf, $pt] = $tiers[$i - 1];
            [$f] = $tiers[$i];
            if ($pt === null) {
                return 'Only the last row can have no upper limit: '.self::label($pf, $pt).' covers every larger group, so '.self::label(...$tiers[$i]).' can never be used.';
            }
            if ($f <= $pt) {
                return 'Group sizes overlap: '.self::label($pf, $pt).' and '.self::label(...$tiers[$i]).' both include '.max($f, $pf).($pt > $f ? ' to '.min($pt, $tiers[$i][1] ?? $pt) : '').'. Each group size can have only one price.';
            }
            if ($f > $pt + 1) {
                $gap = ($pt + 1) === ($f - 1) ? (string) ($pt + 1) : ($pt + 1).' to '.($f - 1);

                return 'There is a gap: no price for '.$gap.' '.(($pt + 1) === ($f - 1) ? 'person' : 'people').' (between '.self::label($pf, $pt).' and '.self::label(...$tiers[$i]).'). The next row must start at '.($pt + 1).'.';
            }
        }

        return null;
    }

    private static function label(int $from, ?int $to): string
    {
        return $to === null ? $from.'+ people' : ($from === $to ? $from.' '.($from === 1 ? 'person' : 'people') : $from.'-'.$to.' people');
    }
}
