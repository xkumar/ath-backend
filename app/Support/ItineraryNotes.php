<?php

namespace App\Support;

use App\Models\Setting;

/** The reusable notes written once in Site settings > Notes and ticked per trip in the trip's Notes tab. */
class ItineraryNotes
{
    public const STYLES = ['info' => 'Information (blue)', 'warn' => 'Warning (amber)'];

    public const ICONS = ['info' => 'Info', 'plane' => 'Flight', 'heli' => 'Helicopter'];

    /** @return array<int, array{id: string, title: string, style: string, icon: string, full: bool, text: string}> */
    public static function all(): array
    {
        return collect(Setting::where('key', 'site_notes')->value('value') ?: [])
            ->filter(fn ($n) => filled($n['id'] ?? null))->values()->all();
    }

    /** id => title, for the trip editor. */
    public static function options(): array
    {
        return collect(self::all())->mapWithKeys(fn ($n) => [$n['id'] => ($n['title'] ?? '') ?: $n['id']])->all();
    }

    /** What the trip page needs: the notes written for this trip first, then the site notes this trip has ticked (in the order of Site settings). */
    public static function forTrip(?array $keys, ?array $custom = []): array
    {
        $out = [];
        foreach ($custom ?? [] as $i => $note) {
            if (filled($note['text'] ?? null) || filled($note['title'] ?? null)) {
                $out[] = ['key' => 'custom-'.$i, 'title' => $note['title'] ?? '', 'style' => 'info', 'icon' => 'info', 'full' => false, 'html' => $note['text'] ?? ''];
            }
        }
        foreach (self::all() as $n) {
            if (in_array($n['id'], $keys ?? [], true) && filled($n['text'] ?? null)) {
                $out[] = ['key' => $n['id'], 'title' => $n['title'] ?? '', 'style' => $n['style'] ?? 'info', 'icon' => $n['icon'] ?? 'info', 'full' => (bool) ($n['full'] ?? false), 'html' => $n['text']];
            }
        }

        return $out;
    }

    private const SVG = [
        'info' => '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5.5M12 7.5v.1"/></svg>',
        'plane' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 16v-2l-8-5V3.5a1.5 1.5 0 0 0-3 0V9l-8 5v2l8-2.5V19l-2 1.5V22l3.5-1 3.5 1v-1.5L13 19v-5.5Z"/></svg>',
        'heli' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h18M12 4v4M5 14a6 6 0 0 1 6-6h3a5 5 0 0 1 5 5v1a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2zM19 11h3M8 21h9M10 17v4M15 17v4"/></svg>',
    ];

    /** The marker that places a note inside any other text. */
    public static function marker(string $id): string
    {
        return '{{note:'.$id.'}}';
    }

    /** The name inside a marker: "{{note:heli}}" and "heli" both give "heli". */
    public static function name(?string $marker): string
    {
        return trim(preg_replace('~^\{\{\s*note:|\}\}$~i', '', trim((string) $marker)));
    }

    /** Replaces every {{note:id}} or {{note:own-name}} in a text with that note, shown in full (a marker alone in its paragraph replaces the paragraph). Unknown ids disappear. */
    public static function expand(string $html): string
    {
        $notes = collect(self::all())->keyBy('id');
        // a note can also be placed by the name given to it in Site settings; the automatic id keeps working
        $named = collect(self::all())->filter(fn ($n) => filled($n['code'] ?? null))->keyBy(fn ($n) => strtolower($n['code']));

        return preg_replace_callback('~(?:<p>\s*)?\{\{\s*note:([\w-]+)\s*\}\}(?:\s*</p>)?~i', function ($m) use ($notes, $named) {
            $n = $named[strtolower($m[1])] ?? $notes[$m[1]] ?? null;
            if (! $n || blank($n['text'] ?? null)) {
                return '';
            }
            $style = ($n['style'] ?? 'info') === 'warn' ? 'warn' : 'info';

            return '<div class="tp-'.$style.' tp-nb"><b>'.(self::SVG[$n['icon'] ?? 'info'] ?? self::SVG['info']).e($n['title'] ?? '').'</b><div class="tp-nc">'.$n['text'].'</div></div>';
        }, $html);
    }
}
