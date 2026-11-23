<?php

namespace App\Support\TripImport;

use App\Support\ActivityTypes;
use App\Support\Meals;

/**
 * The fact lines under each day of the old itinerary ("Max. Altitude: Namche Bazaar (3,440 m / 11,286 ft)", "Trekking Distance: 12.3 km / 7.64 mi",
 * "Duration: 5-6 hrs trek", "Overnight at a Guesthouse", "Breakfast, Lunch and Dinner included") turned into the fields of an itinerary day:
 * altitudes, activities with their duration, trekking / driving distance, overnight and meals.
 */
final class DaySpecs
{
    /** Words in a duration that tell the kind of activity (first match wins), as keys of Site settings > activity types. */
    private const KINDS = [
        'heli' => '/\bhel(?:i|icopter)\b/i',
        'flight' => '/\b(?:flights?|fly|flying)\b/i',
        'transfer' => '/\btransfers?\b/i',
        'drive' => '/\b(?:driv(?:e|ing)|drive)\b/i',
        'ride' => '/\b(?:rides?|riding|cycling|biking)\b/i',
        'sightseeing' => '/\bsightseeing\b/i',
        'climb' => '/\bclimb(?:ing)?\b/i',
        'hike' => '/\bhik(?:e|ing)\b/i',
        'trek' => '/\b(?:trek|trekking|walk|walking)\b/i',
        'tour' => '/\btour\b/i',
    ];

    /**
     * @param  list<array{kind: string, text: string}>  $lines  as read by TripExtractor
     * @param  string  $tripText  the trip's title and activity, to choose between bike and motorbike and the kind of an unnamed activity
     * @return array{altitudes: ?list<array{place: string, altitude_m: int}>, activities: list<array{type: string, duration: string}>, distance_km: ?float, driving_distance_km: ?float, accommodation: ?string, meal_options: ?list<string>, unread: list<string>}
     */
    public static function parse(array $lines, string $tripText = ''): array
    {
        $out = ['altitudes' => null, 'activities' => [], 'distance_km' => null, 'driving_distance_km' => null, 'accommodation' => null, 'meal_options' => null, 'unread' => []];
        $default = preg_match('/trek|hik|climb|expedition/i', $tripText) ? 'trek' : 'tour';

        foreach ($lines as $line) {
            $text = trim($line['text']);
            switch ($line['kind']) {
                case 'altitude':
                    $body = trim(preg_replace('/^Max\.?\s*Altitude\s*:?\s*/i', '', $text) ?? $text);
                    $alts = self::altitudes($body);
                    if ($alts) {
                        $out['altitudes'] = array_merge($out['altitudes'] ?? [], $alts);
                    } elseif (preg_match('/\b(?:hrs?|hours?|mins?|minutes?)\b/i', $body)) {
                        self::durations($body, $default, $tripText, $out);   // a flight or drive written on the altitude line
                    } elseif ($body !== '') {
                        $out['unread'][] = $text;
                    }
                    break;
                case 'distance':
                    if (preg_match('/([\d.,]+)\s*km/i', $text, $m)) {
                        $out['distance_km'] = (float) str_replace(',', '', $m[1]);
                    } elseif (preg_match('/([\d.,]+)\s*mi/i', $text, $m)) {
                        $out['distance_km'] = round((float) str_replace(',', '', $m[1]) * 1.609, 1);
                    } else {
                        $out['unread'][] = $text;
                    }
                    break;
                case 'duration':
                    $body = trim(preg_replace('/^Duration\s*:?\s*/i', '', $text) ?? $text);
                    if ($alts = (preg_match('/^[^()]+\(\s*[\d,]+\s*m\b/', $body) && ! preg_match('/\b(?:hrs?|hours?|mins?|minutes?)\b/i', $body)) ? self::altitudes($body) : []) {
                        $out['altitudes'] = array_merge($out['altitudes'] ?? [], $alts);   // an altitude written on the duration line
                    } else {
                        self::durations($body, $default, $tripText, $out);
                    }
                    break;
                case 'overnight':
                    $stay = trim(preg_replace('/^Overnight\s*(?:stay)?\s*(?:at|in|:)?\s*(?:an?\s+)?/i', '', $text) ?? $text, " .\u{00A0}");
                    $out['accommodation'] = $stay !== '' ? mb_strtoupper(mb_substr($stay, 0, 1)).mb_substr($stay, 1) : null;
                    break;
                case 'meals':
                    $out['meal_options'] = Meals::parse($text) ?: null;
                    break;
            }
        }

        return $out;
    }

    /** "Hotel Everest View (3,880 m/12,730 ft), Namche Bazaar (3,440 m)" -> places with metres. */
    private static function altitudes(string $text): array
    {
        $rows = [];
        if (preg_match_all('/([^(),&;]*?)\s*\(\s*([\d,]+)\s*m\b[^)]*\)/u', $text, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                $place = trim(preg_replace('/^(?:and|&)\s+/i', '', trim($x[1])) ?? '', " \t,;:-–");
                $rows[] = ['place' => $place, 'altitude_m' => (int) str_replace(',', '', $x[2])];
            }
        }

        if (! $rows && preg_match('/^\s*([\d,]+)\s*m\b/', $text, $m)) {
            $rows[] = ['place' => '', 'altitude_m' => (int) str_replace(',', '', $m[1])];   // "1,400 m / 4,593 ft" with no place
        }

        return $rows;
    }

    /** "5-6 hrs drive, 3 hrs trek (12 km / 7 mi)" -> one activity for each part, and the distance in the brackets. */
    private static function durations(string $body, string $default, string $tripText, array &$out): void
    {
        $body = trim($body, " .\u{00A0}");
        // "Distance: 40 km, 4-5 hrs ride": the distance goes to the distance field
        if (preg_match('/^Distance\s*:\s*([\d.,]+)\s*km\s*,?\s*/i', $body, $m)) {
            $out['distance_km'] = (float) str_replace(',', '', $m[1]);
            $body = trim(substr($body, strlen($m[0])));
        }
        $parts = preg_split('/\s*(?:,\s*&?|&|\band\b)\s*(?=\d)/iu', $body) ?: [$body];
        $known = collect(ActivityTypes::all())->pluck('key')->all();

        foreach ($parts as $part) {
            $part = trim($part, " ,.");
            if ($part === '') {
                continue;
            }
            $kind = null;
            foreach (self::KINDS as $key => $re) {
                if (preg_match($re, $part, $m, PREG_OFFSET_CAPTURE)) {
                    $kind = $key;
                    $part = trim(substr($part, 0, $m[0][1]).' '.substr($part, $m[0][1] + strlen($m[0][0])));   // the word is the activity's name, not part of its duration
                    break;
                }
            }
            if ($kind === 'ride') {
                $kind = preg_match('/motor/i', $tripText) ? 'motorbike' : 'bike';
            }
            $kind ??= $default;

            // "(40 km / 25 mi)" in the brackets is the distance of that activity
            if (preg_match('/\(\s*([\d.,]+)\s*km[^)]*\)/i', $part, $d)) {
                $km = (float) str_replace(',', '', $d[1]);
                $out[in_array($kind, ['drive', 'transfer'], true) ? 'driving_distance_km' : 'distance_km'] ??= $km;
                $part = trim(str_replace($d[0], '', $part));
            }
            $part = trim(preg_replace(['/(?<=minutes)[’\']/u', '/\s{2,}/', '/\s+(?=[,.])/'], ['', ' ', ''], $part) ?? $part, " ,.");
            if ($part === '') {
                continue;
            }
            $out['activities'][] = ['type' => in_array($kind, $known, true) ? $kind : ($known[0] ?? $kind), 'duration' => $part];
        }
    }
}
