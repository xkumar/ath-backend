<?php

namespace App\Support;

use App\Models\Setting;

/** The kinds of activity an itinerary day can list (Flight, Drive, Trek...), managed in Site settings. */
class ActivityTypes
{
    public const DEFAULTS = [
        ['key' => 'flight', 'name' => 'Flight', 'icon' => 'flight', 'suffix' => false],
        ['key' => 'heli', 'name' => 'Heli flight', 'icon' => 'heli', 'suffix' => false],
        ['key' => 'drive', 'name' => 'Drive', 'icon' => 'car', 'suffix' => false],
        ['key' => 'transfer', 'name' => 'Transfer', 'icon' => 'transfer', 'suffix' => false],
        ['key' => 'trek', 'name' => 'Trek', 'icon' => 'walk', 'suffix' => true],
        ['key' => 'hike', 'name' => 'Hike', 'icon' => 'hike', 'suffix' => true],
        ['key' => 'climb', 'name' => 'Climb', 'icon' => 'mountain', 'suffix' => true],
        ['key' => 'tour', 'name' => 'Tour', 'icon' => 'camera', 'suffix' => true],
        ['key' => 'sightseeing', 'name' => 'Sightseeing', 'icon' => 'binoculars', 'suffix' => true],
        ['key' => 'bike', 'name' => 'Bike', 'icon' => 'bike', 'suffix' => false],
        ['key' => 'motorbike', 'name' => 'Motorbike', 'icon' => 'motorbike', 'suffix' => false],
    ];

    /** @return array<int, array{key: string, name: string, icon: string, suffix: bool}> */
    public static function all(): array
    {
        $list = Setting::where('key', 'day_activity_types')->first()?->value;

        return is_array($list) && $list ? array_values($list) : self::DEFAULTS;
    }

    /** key => name, for the select in the itinerary editor */
    public static function options(): array
    {
        return collect(self::all())->pluck('name', 'key')->all();
    }

    public static function find(?string $key): ?array
    {
        return collect(self::all())->firstWhere('key', $key);
    }

    /** What the trip page needs for one activity row. */
    public static function present(?string $key): array
    {
        $t = self::find($key);

        return [
            'label' => $t ? $t['name'].(! empty($t['suffix']) ? ' duration' : '') : ucfirst((string) $key),
            'icon' => ActivityIcons::key($t['icon'] ?? null),   // the picture's key; the page draws it from the icon registry
        ];
    }
}
