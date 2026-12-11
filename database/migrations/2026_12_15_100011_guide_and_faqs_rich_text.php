<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // The travel guide of a destination and the FAQ answers of destinations and activities are now written in the rich text editor
    public function up(): void
    {
        // plain text becomes paragraphs (a blank line starts a new one); text that is already rich is left alone
        $html = function (?string $value): ?string {
            $text = trim((string) $value);
            if ($text === '' || str_starts_with($text, '<')) {
                return $value;
            }

            return collect(preg_split('/\R{2,}/', $text))->map('trim')->filter()->map(fn ($p) => '<p>'.nl2br(e($p, false), false).'</p>')->implode('');
        };
        $list = function (?string $json, string $key) use ($html): ?string {
            $rows = json_decode((string) $json, true);
            if (! is_array($rows)) {
                return $json;
            }
            foreach ($rows as &$row) {
                if (isset($row[$key])) {
                    $row[$key] = $html($row[$key]);
                }
            }

            return json_encode($rows);
        };

        foreach (DB::table('destinations')->get(['id', 'guide_intro', 'guide', 'faqs']) as $d) {
            DB::table('destinations')->where('id', $d->id)->update(['guide_intro' => $html($d->guide_intro), 'guide' => $list($d->guide, 'text'), 'faqs' => $list($d->faqs, 'answer')]);
        }
        foreach (DB::table('activities')->get(['id', 'faqs']) as $a) {
            DB::table('activities')->where('id', $a->id)->update(['faqs' => $list($a->faqs, 'answer')]);
        }
    }

    public function down(): void {}
};
