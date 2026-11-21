<?php

use App\Models\HomepageSection;
use Illuminate\Database\Migrations\Migration;

/**
 * The FAQ section's rich-text introduction has its own field name now (intro_html). Sections whose introduction was saved as an editor
 * document (an object, which crashed the home page) get it back as text; the FAQ introduction (HTML) moves to its new field.
 */
return new class extends Migration
{
    public function up(): void
    {
        $words = function ($v): string {
            $parts = [];
            array_walk_recursive($v, function ($val, $key) use (&$parts) {
                if ($key === 'text' && is_string($val)) {
                    $parts[] = $val;
                }
            });

            return trim(preg_replace('/\s+/', ' ', implode(' ', $parts)));
        };
        foreach (HomepageSection::all() as $s) {
            $d = $s->data ?? [];
            if ($s->type === 'faq' && is_string($d['intro'] ?? null) && ! isset($d['intro_html'])) {
                $d['intro_html'] = $d['intro'];
                unset($d['intro']);
            } elseif (is_array($d['intro'] ?? null)) {
                $d['intro'] = $words($d['intro']);
            } else {
                continue;
            }
            $s->update(['data' => $d]);
        }
    }

    public function down(): void {}
};
