<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/** "Travel that gives back": the text and the ticked points become one rich text (a paragraph and a bulleted list). */
return new class extends Migration
{
    public function up(): void
    {
        $page = Page::where('template', 'about')->first();
        if (! $page) {
            return;
        }
        $s = $page->sections ?? [];
        if (empty($s['give_body']) && (! empty($s['give_text']) || ! empty($s['give_points']))) {
            $points = collect($s['give_points'] ?? [])->pluck('text')->filter()->map(fn ($t) => '<li>'.e($t).'</li>')->implode('');
            $s['give_body'] = (! empty($s['give_text']) ? '<p>'.e($s['give_text']).'</p>' : '').($points ? '<ul>'.$points.'</ul>' : '');
        }
        unset($s['give_text'], $s['give_points']);
        $page->sections = $s;
        $page->save();
    }

    public function down(): void
    {
    }
};
