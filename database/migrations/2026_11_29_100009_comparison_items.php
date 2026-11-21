<?php

use App\Models\HomepageSection;
use Illuminate\Database\Migrations\Migration;

/** The comparison section has no shared rows any more: each option keeps its own list of items (text and an include toggle). The old rows and their values become that list. */
return new class extends Migration
{
    public function up(): void
    {
        $s = HomepageSection::where('type', 'comparison')->first();
        if (! $s) {
            return;
        }
        $d = $s->data ?? [];
        $rows = collect($d['rows'] ?? [])->mapWithKeys(fn ($r) => [$r['id'] ?? null => $r['label'] ?? ''])->all();
        $d['options'] = collect($d['options'] ?? [])->map(function ($o) use ($rows) {
            if (! isset($o['items'])) {
                $values = collect($o['values'] ?? [])->keyBy('row');
                $o['items'] = collect($rows)->map(function ($label, $id) use ($values) {
                    $v = $values[$id] ?? null;
                    $included = (bool) ($v['included'] ?? false);

                    return ['text' => ($included && filled($v['text'] ?? null)) ? $v['text'] : $label, 'included' => $included];
                })->values()->all();
            }
            unset($o['values']);

            return $o;
        })->values()->all();
        unset($d['rows']);
        $s->update(['data' => $d]);
    }

    public function down(): void {}
};
