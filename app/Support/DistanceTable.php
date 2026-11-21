<?php

namespace App\Support;

use App\Models\Trip;

/** Builds the rows of the distance table (day, start, end, distance, duration, max. altitude) from the itinerary days. */
class DistanceTable
{
    /** @return list<array{day: string, start: string, end: string, distance_km: float|int|null, duration: ?string, altitude_m: ?int}> */
    public static function fromItinerary(Trip $trip): array
    {
        $rows = [];
        $previousEnd = '';
        foreach ($trip->itineraryDays()->reorder('day_no')->get() as $day) {
            $altitudes = collect($day->altitudes ?? [])->filter(fn ($a) => ! empty($a['altitude_m']));
            $end = self::place((string) $day->accommodation) ?: (string) ($altitudes->last()['place'] ?? '');
            $start = $previousEnd ?: (string) ($altitudes->first()['place'] ?? $end);
            $rows[] = [
                'day' => 'Day '.$day->day_no,
                'start' => $start,
                'end' => $end,
                'distance_km' => $day->distance_km !== null ? (float) $day->distance_km : null,
                'duration' => self::walking($day->activities ?? []),
                'altitude_m' => $altitudes->isNotEmpty() ? (int) $altitudes->max('altitude_m') : null,
            ];
            $previousEnd = $end ?: $previousEnd;
        }

        return $rows;
    }

    /** "Guesthouse in Phakding" -> "Phakding"; "3-star hotel in Kathmandu" -> "Kathmandu". */
    private static function place(string $overnight): string
    {
        return preg_match('/\s+in\s+(.+)$/i', trim($overnight), $m) ? trim($m[1]) : '';
    }

    /** The time on foot of a day (the trek, hike or climb activity); a day without one lists whatever durations it has. */
    private static function walking(array $activities): ?string
    {
        $a = collect($activities)->filter(fn ($x) => filled($x['duration'] ?? null));
        $foot = $a->whereIn('type', ['trek', 'hike', 'climb']);

        return ($foot->isNotEmpty() ? $foot : $a)->pluck('duration')->implode(', ') ?: null;
    }
}
