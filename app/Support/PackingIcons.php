<?php

namespace App\Support;

use App\Models\Setting;

/** The icon of a packing category: the one chosen in Site settings > Packing categories, else one matched from its name, else "others". */
class PackingIcons
{
    /** word in the category name => icon of the Icons screen (the matching the trip page used before icons could be chosen) */
    public const BY_WORD = [
        'general' => 'pack-equipment-general', 'climbing' => 'pack-climbing', 'biking' => 'pack-mountain-biking', 'motorcycl' => 'pack-motorcycling',
        'head' => 'pack-upper-body', 'upper' => 'pack-torso', 'torso' => 'pack-torso', 'lower' => 'pack-lower-body', 'feet' => 'pack-feet', 'foot' => 'pack-feet', 'hand' => 'pack-hand-gloves',
        'glove' => 'pack-hand-gloves', 'under' => 'pack-undergarments', 'document' => 'pack-documents', 'first' => 'pack-first-aid', 'medical' => 'pack-first-aid',
    ];

    public const FALLBACK = 'pack-others';

    /** The icon matched from the words of a name, or null. */
    public static function guess(string $name): ?string
    {
        foreach (self::BY_WORD as $word => $icon) {
            if (str_contains(strtolower($name), $word)) {
                return $icon;
            }
        }

        return null;
    }

    /** @return array<string, ?string> category name => icon chosen in the settings */
    public static function chosen(): array
    {
        $out = [];
        foreach ((array) (Setting::where('key', 'packing_categories')->first()?->value ?? []) as $c) {
            if (is_array($c) && filled($c['name'] ?? null)) {
                $out[$c['name']] = $c['icon'] ?? null;
            }
        }

        return $out;
    }

    /** The icon name for a category (always one that exists in the Icons screen when possible). */
    public static function for(string $category, ?array $chosen = null): string
    {
        $icon = ($chosen ?? self::chosen())[$category] ?? null;

        return ($icon && isset(IconRegistry::all()[$icon])) ? $icon : (self::guess($category) ?? self::FALLBACK);
    }
}
