<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/** The policy page's contents list is made from its Heading 2s only: remove the groups that were saved. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (Page::where('template', 'policy')->get() as $page) {
            $s = $page->sections ?? [];
            if (array_key_exists('toc_groups', $s)) {
                unset($s['toc_groups']);
                $page->update(['sections' => $s]);
            }
        }
    }

    public function down(): void {}
};
