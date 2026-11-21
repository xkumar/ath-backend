<?php

namespace App\Support;

use App\Models\Trip;

/** Builds the elevation profile points from the "Max. altitude" places of each itinerary day, in walking order. */
class ElevationProfile
{
    /** @return list<array{day: string, label: string, altitude_m: int}> */
    public static function fromItinerary(Trip $trip): array
    {
        $points = [];
        foreach ($trip->itineraryDays()->reorder('day_no')->get() as $day) {
            foreach ((array) ($day->altitudes ?? []) as $row) {
                if (empty($row['altitude_m'])) {
                    continue;
                }
                $points[] = [
                    'day' => 'Day '.$day->day_no,
                    'label' => filled($row['place'] ?? null) ? trim($row['place']) : 'Day '.$day->day_no,
                    'altitude_m' => (int) $row['altitude_m'],
                ];
            }
        }

        return $points;
    }
}
