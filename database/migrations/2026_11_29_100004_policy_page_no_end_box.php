<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/** The policy page has no "Box at the end" any more: remove the text that was saved in it. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (Page::where('template', 'policy')->get() as $page) {
            $s = $page->sections ?? [];
            if (array_key_exists('end_note', $s)) {
                unset($s['end_note']);
                $page->update(['sections' => $s]);
            }
        }
    }

    public function down(): void {}
};
