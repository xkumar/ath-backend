<?php

namespace App\Support;

/** The icons that can be chosen for an itinerary activity type (Trek, Flight…): the "activity" set of the icon registry. */
class ActivityIcons
{
    /** The key to use for an icon, falling back to the trekker. */
    public static function key(?string $key): string
    {
        return $key && IconRegistry::has('activity', $key) ? $key : 'walk';
    }

    /** Options for a Select: the icon drawn next to its name (needs allowHtml()). */
    public static function options(): array
    {
        return collect(IconRegistry::set('activity'))->map(fn ($icon) => IconRegistry::option($icon))->all();
    }
}
