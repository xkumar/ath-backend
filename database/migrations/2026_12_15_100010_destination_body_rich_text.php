<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // "More text" of a destination is now written in the rich text editor: turn the plain text into paragraphs (a blank line started a new one)
    public function up(): void
    {
        foreach (DB::table('destinations')->whereNotNull('body')->get(['id', 'body']) as $d) {
            $text = trim($d->body);
            if ($text === '' || str_starts_with($text, '<')) {
                continue;   // nothing there, or already rich text
            }
            $html = collect(preg_split('/\R{2,}/', $text))->map('trim')->filter()->map(fn ($p) => '<p>'.nl2br(e($p, false), false).'</p>')->implode('');
            DB::table('destinations')->where('id', $d->id)->update(['body' => $html]);
        }
    }

    public function down(): void {}
};
