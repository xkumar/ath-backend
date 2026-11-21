<?php

namespace App\Support;

/** The meals included in a trip: a list of choices in the trip editor, shown as one sentence ("Breakfast, lunch and dinner included"). */
class Meals
{
    public const OPTIONS = ['breakfast' => 'Breakfast', 'lunch' => 'Lunch', 'dinner' => 'Dinner', 'farewell_dinner' => 'Farewell Dinner'];

    /** @param array<int,string>|null $keys */
    public static function format(?array $keys): ?string
    {
        $names = collect(self::OPTIONS)->only((array) $keys)->map(fn ($l) => mb_strtolower($l))->values();
        if ($names->isEmpty()) {
            return null;
        }
        $list = $names->count() > 1 ? $names->slice(0, -1)->implode(', ').' and '.$names->last() : $names->first();

        return mb_strtoupper(mb_substr($list, 0, 1)).mb_substr($list, 1).' included';
    }

    /** The old free-text value ("Included", "Breakfast and lunch", "Not included") as a list of choices. */
    public static function parse(?string $text): array
    {
        $t = mb_strtolower(trim((string) $text));
        if ($t === '' || preg_match('/\b(not included|no meals?|none|excluded)\b/', $t)) {
            return [];
        }
        $found = [];
        foreach (['breakfast', 'lunch'] as $k) {
            if (str_contains($t, $k)) {
                $found[] = $k;
            }
        }
        if (preg_match('/farewell/', $t)) {
            $found[] = 'dinner';
            $found[] = 'farewell_dinner';
        } elseif (str_contains($t, 'dinner')) {
            $found[] = 'dinner';
        }
        if (! $found) {   // "Included", "All meals"…
            $found = ['breakfast', 'lunch', 'dinner'];
        }

        return array_values(array_unique($found));
    }
}
