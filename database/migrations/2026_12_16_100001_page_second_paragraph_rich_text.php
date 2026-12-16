<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The "Second paragraph" of the About us, Our fleets and Legal documents pages is now a rich text field called "Text".
 * The plain text already written is turned into paragraphs. Fleets and Legal documents keep it under a new name
 * (body_text): "text" is a plain box in another page layout.
 */
return new class extends Migration
{
    /** template => [old name, new name] */
    private const FIELDS = ['about' => ['tagline', 'tagline'], 'fleets' => ['text', 'body_text'], 'legal-documents' => ['text', 'body_text']];

    public function up(): void
    {
        foreach (self::FIELDS as $template => [$old, $new]) {
            foreach (DB::table('pages')->where('template', $template)->get(['id', 'sections']) as $page) {
                $sections = json_decode($page->sections ?? '[]', true) ?: [];
                $text = trim((string) ($sections[$old] ?? ''));
                if ($text === '' || str_starts_with($text, '<')) {
                    continue;   // nothing written (the layout's own text is shown), or already rich text
                }
                unset($sections[$old]);
                $sections[$new] = collect(preg_split('/\R{2,}/', $text))->map('trim')->filter()->map(fn ($p) => '<p>'.nl2br(e($p, false), false).'</p>')->implode('');
                DB::table('pages')->where('id', $page->id)->update(['sections' => json_encode($sections)]);
            }
        }
    }

    public function down(): void {}
};
