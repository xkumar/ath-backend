<?php

namespace App\Support;

use App\Models\Trip;
use Illuminate\Support\Facades\DB;

/** The "Good to know" topics of a trip (title + text), edited as a repeater in the trip form and stored one row per topic, in order. */
class NoticeSync
{
    /** @return array<int, array{title: string, body: ?string}> */
    public static function load(Trip $trip): array
    {
        return $trip->notices()->get()->map(fn ($n) => ['title' => $n->title, 'body' => $n->body])->all();
    }

    private static function normalise(array $rows): array
    {
        return collect($rows)->filter(fn ($x) => filled($x['title'] ?? null))->map(fn ($x) => [(string) $x['title'], (string) ($x['body'] ?? '')])->values()->all();
    }

    /** Replaces the trip's topics with the rows from the form. All or nothing; unchanged lists are left alone. */
    public static function apply(Trip $trip, array $rows): void
    {
        if (self::normalise($rows) === self::normalise(self::load($trip))) {
            return;   // nothing changed: keep the rows as they are
        }

        DB::transaction(function () use ($trip, $rows) {
            $new = [];
            $sort = 0;
            foreach (array_values($rows) as $row) {
                if (blank($row['title'] ?? null)) {
                    continue;
                }
                $new[] = ['title' => $row['title'], 'body' => (string) ($row['body'] ?? ''), 'sort' => $sort++];
            }
            ContentBackup::keepIfShrinking($trip, 'good-to-know', $trip->notices()->get(['title', 'body', 'sort'])->toArray(), count($new));
            $trip->notices()->delete();
            foreach ($new as $row) {
                $trip->notices()->create($row);
            }
        });
    }
}
