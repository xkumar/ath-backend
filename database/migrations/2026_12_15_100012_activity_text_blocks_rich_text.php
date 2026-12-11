<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // The blocks of an activity's "Text with headings" are now written in the rich text editor
    public function up(): void
    {
        foreach (DB::table('activities')->whereNotNull('content')->get(['id', 'content']) as $a) {
            $blocks = json_decode($a->content, true);
            if (! is_array($blocks)) {
                continue;
            }
            foreach ($blocks as &$block) {
                $text = trim((string) ($block['text'] ?? ''));
                if ($text !== '' && ! str_starts_with($text, '<')) {
                    // plain text becomes paragraphs (a blank line starts a new one)
                    $block['text'] = collect(preg_split('/\R{2,}/', $text))->map('trim')->filter()->map(fn ($p) => '<p>'.nl2br(e($p, false), false).'</p>')->implode('');
                }
            }
            unset($block);
            DB::table('activities')->where('id', $a->id)->update(['content' => json_encode($blocks)]);
        }
    }

    public function down(): void {}
};
