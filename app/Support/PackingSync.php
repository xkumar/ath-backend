<?php

namespace App\Support;

use App\Models\Trip;
use Illuminate\Support\Facades\DB;

/** The packing list is edited as categories that each hold items; stored as one row per item (category, name, quantity, description) in display order. */
class PackingSync
{
    /** @return array<int, array{category: string, items: array<int, array{text: string, quantity: ?string, description: ?string}>}> */
    public static function load(Trip $trip): array
    {
        $groups = [];
        foreach ($trip->packingItems()->get() as $item) {
            $note = $trip->packing_notes[$item->category] ?? [];
            $groups[$item->category] ??= ['category' => $item->category, 'note_on' => (bool) ($note['on'] ?? false), 'note' => $note['html'] ?? '', 'items' => []];
            $groups[$item->category]['items'][] = ['text' => $item->text, 'quantity' => $item->quantity, 'description' => $item->description];
        }

        return array_values($groups);
    }

    /** The note of each category: a switch and the text; only categories that have one are kept. */
    private static function saveNotes(Trip $trip, array $groups): void
    {
        $notes = [];
        foreach ($groups as $g) {
            $category = trim((string) ($g['category'] ?? ''));
            $html = (string) ($g['note'] ?? '');
            $on = (bool) ($g['note_on'] ?? false);
            if ($category !== '' && ($on || filled(strip_tags($html)))) {
                $notes[$category] = ['on' => $on, 'html' => filled(strip_tags($html)) ? $html : ''];
            }
        }
        if (($trip->packing_notes ?? []) != $notes) {
            $trip->forceFill(['packing_notes' => $notes ?: null])->saveQuietly();
        }
    }

    private static function normalise(array $groups): array
    {
        return collect($groups)->map(fn ($g) => [trim((string) ($g['category'] ?? '')), collect($g['items'] ?? [])->filter(fn ($i) => filled($i['text'] ?? null))->map(fn ($i) => [(string) $i['text'], (string) ($i['quantity'] ?? ''), filled(strip_tags((string) ($i['description'] ?? ''))) ? (string) $i['description'] : ''])->values()->all()])->filter(fn ($g) => $g[0] !== '')->values()->all();
    }

    /** Replaces the trip's items with the groups from the form. All or nothing; unchanged lists are left alone. */
    public static function apply(Trip $trip, array $groups): void
    {
        self::saveNotes($trip, $groups);
        if (self::normalise($groups) === self::normalise(self::load($trip))) {
            return;   // nothing changed: keep the rows as they are
        }

        DB::transaction(function () use ($trip, $groups) {
            $rows = [];
            $sort = 0;
            foreach (array_values($groups) as $group) {
                $category = trim((string) ($group['category'] ?? ''));
                foreach (array_values((array) ($group['items'] ?? [])) as $item) {
                    if ($category === '' || blank($item['text'] ?? null)) {
                        continue;
                    }
                    $rows[] = [
                        'category' => $category,
                        'text' => $item['text'],
                        'quantity' => filled($item['quantity'] ?? null) ? $item['quantity'] : null,
                        'description' => filled(strip_tags((string) ($item['description'] ?? ''))) ? $item['description'] : null,
                        'sort' => $sort++,
                    ];
                }
            }
            ContentBackup::keepIfShrinking($trip, 'packing', $trip->packingItems()->get(['category', 'text', 'quantity', 'description', 'sort'])->toArray(), count($rows));
            $trip->packingItems()->delete();
            foreach ($rows as $row) {
                $trip->packingItems()->create($row);
            }
        });
    }
}
