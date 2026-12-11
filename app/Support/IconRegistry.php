<?php

namespace App\Support;

use App\Models\Icon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * The icons of the site. They live in the icons table (Website > Icons); the built-in ones are copied in from
 * resources/icons.json, which tools/build_icons.py writes from the svg files in frontend/src/icons/svg.
 */
class IconRegistry
{
    /** The sets of icons and where each is used. */
    public const SETS = [
        'trip' => 'Trip page: the facts box (country, duration, altitude…)',
        'day' => 'Trip page: the facts under each itinerary day',
        'activity' => 'Itinerary activity types (chosen in Site settings)',
        'inc' => 'Trip page: what is included, by group',
        'status' => 'Trip page: departure status badges',
        'ui' => 'Buttons, arrows, ticks, share, search and the other small controls of the site',
        'brand' => 'WhatsApp and the social networks',
        'hero' => 'Home page: the trust bar under the hero',
        'tabs' => 'Home page: the tabs of "Find your next adventure"',
        'why' => 'Home page and About: the "Why choose Ace" illustrations',
        'about' => 'About us: the coloured illustrations',
        'pack' => 'Trip page: equipment and packing list (one general illustration is a picture, kept as a file)',
        'chip' => 'Team member pages: the small icons before each credential chip',
        'guide' => 'Destination pages: travel guide',
        'custom' => 'Other: icons you added for any spot',
    ];

    /** Large fixed-colour illustrations: not sent with every page, loaded as image files instead. */
    public const IMAGE_SETS = [];

    private const KEY = 'icons.registry';

    /** A picture inside an svg (not a drawing): big, so it is loaded as a file from /api/icons/{name}.svg instead of travelling with every page. */
    public static function isPicture(array $icon): bool
    {
        return str_contains($icon['body'], '<image');
    }

    public static function forget(): void
    {
        Cache::forget(self::KEY);
    }

    /** @return array<string, array{set: string, viewBox: string, label: string, body: string}> name ("activity-walk") => icon */
    public static function all(): array
    {
        return Cache::remember(self::KEY, 3600, function () {
            if (Schema::hasTable('icons') && Icon::query()->exists()) {
                return Icon::query()->orderBy('set')->orderBy('name')->get()->mapWithKeys(fn (Icon $i) => [$i->getKeyNameForPage() => [
                    'set' => $i->set, 'viewBox' => $i->view_box, 'label' => $i->label, 'body' => $i->body,
                ]])->all();
            }

            return (array) json_decode((string) @file_get_contents(resource_path('icons.json')), true);
        });
    }

    /** The icons of one set, keyed by their short name ("walk"). @return array<string, array{label: string, viewBox: string, body: string}> */
    public static function set(string $set): array
    {
        $out = [];
        foreach (self::all() as $name => $icon) {
            if ($icon['set'] === $set) {
                $out[substr($name, strlen($set) + 1)] = $icon;
            }
        }

        return $out;
    }

    public static function has(string $set, string $key): bool
    {
        return isset(self::all()[$set.'-'.$key]);
    }

    /** A picker option: the icon drawn next to its name (use with allowHtml()). */
    public static function option(array $icon): string
    {
        return '<span style="display:inline-flex;align-items:center;gap:10px"><svg viewBox="'.e($icon['viewBox']).'" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">'.$icon['body'].'</svg>'.e($icon['label']).'</span>';
    }

    /** Every icon of the Icons section, grouped by set and drawn next to its name, for a Select with ->allowHtml(). */
    public static function selectOptions(): array
    {
        return collect(self::all())->reject(fn ($i) => in_array($i['set'], self::IMAGE_SETS, true))
            ->groupBy('set', true)->mapWithKeys(fn ($g, $set) => [(self::SETS[$set] ?? $set) => $g->map(fn ($i) => self::option($i))->all()])->all();
    }
}
