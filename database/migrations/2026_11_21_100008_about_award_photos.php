<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/** Recognition: a slider of award photos replaces the list of years. */
return new class extends Migration
{
    public function up(): void
    {
        $page = Page::where('template', 'about')->first();
        if (! $page) {
            return;
        }
        $s = $page->sections ?? [];
        unset($s['award_years']);
        $page->sections = $s;
        $page->save();
    }

    public function down(): void
    {
    }
};
