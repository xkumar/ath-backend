<?php

namespace App\Support;

use App\Models\Trip;
use Illuminate\Support\Facades\DB;

/** A trip's FAQs are edited as groups that each hold questions; stored as one row per question (group, question, answer) in display order. */
class FaqSync
{
    /** @return array<int, array{group: string, items: array<int, array{question: string, answer: ?string}>}> */
    public static function load(Trip $trip): array
    {
        $groups = [];
        foreach ($trip->faqs()->get() as $faq) {
            $name = $faq->group_name ?: 'General';
            $groups[$name] ??= ['group' => $name, 'items' => []];
            $groups[$name]['items'][] = ['question' => $faq->question, 'answer' => $faq->answer];
        }

        return array_values($groups);
    }

    private static function normalise(array $groups): array
    {
        return collect($groups)->map(fn ($g) => [trim((string) ($g['group'] ?? '')), collect($g['items'] ?? [])->filter(fn ($i) => filled($i['question'] ?? null))->map(fn ($i) => [(string) $i['question'], (string) ($i['answer'] ?? '')])->values()->all()])->filter(fn ($g) => $g[0] !== '')->values()->all();
    }

    /** Replaces the trip's FAQs with the groups from the form. All or nothing; unchanged lists are left alone. */
    public static function apply(Trip $trip, array $groups): void
    {
        if (self::normalise($groups) === self::normalise(self::load($trip))) {
            return;   // nothing changed: keep the rows as they are
        }

        DB::transaction(function () use ($trip, $groups) {
            $rows = [];
            $sort = 0;
            foreach (array_values($groups) as $group) {
                $name = trim((string) ($group['group'] ?? ''));
                foreach (array_values((array) ($group['items'] ?? [])) as $item) {
                    if ($name === '' || blank($item['question'] ?? null)) {
                        continue;
                    }
                    $rows[] = ['group_name' => $name, 'question' => $item['question'], 'answer' => (string) ($item['answer'] ?? ''), 'sort' => $sort++];
                }
            }
            ContentBackup::keepIfShrinking($trip, 'faqs', $trip->faqs()->get(['group_name', 'question', 'answer', 'sort'])->toArray(), count($rows));
            $trip->faqs()->delete();
            foreach ($rows as $row) {
                $trip->faqs()->create($row);
            }
        });
    }
}
