<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/** "Why travellers choose Ace" now shows the home page's "Why choose Ace" points, so the About page keeps none of its own. */
return new class extends Migration
{
    public function up(): void
    {
        $page = Page::where('template', 'about')->first();
        if (! $page) {
            return;
        }
        $s = $page->sections ?? [];
        unset($s['why'], $s['why_kicker'], $s['why_heading'], $s['why_text'], $s['why_visible']);
        $page->sections = $s;
        $page->save();
    }

    public function down(): void
    {
    }
};
