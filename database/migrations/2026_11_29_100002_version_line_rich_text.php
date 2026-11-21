<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/** The "Version line" of a policy page is rich text now (it can hold its own link): a plain-text line becomes a paragraph, and the old separate link fields move into it. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (Page::where('template', 'policy')->get() as $page) {
            $s = $page->sections ?? [];
            if (blank($s['updated'] ?? null) || str_contains((string) $s['updated'], '<')) {
                unset($s['updated_link_label'], $s['updated_link_url']);
                $page->update(['sections' => $s]);
                continue;
            }
            $html = '<p>'.e($s['updated']);
            if (filled($s['updated_link_label'] ?? null) && filled($s['updated_link_url'] ?? null)) {
                $html .= ' · <a href="'.e($s['updated_link_url']).'">'.e($s['updated_link_label']).'</a>';
            }
            $s['updated'] = $html.'</p>';
            unset($s['updated_link_label'], $s['updated_link_url']);
            $page->update(['sections' => $s]);
        }
    }

    public function down(): void {}
};
