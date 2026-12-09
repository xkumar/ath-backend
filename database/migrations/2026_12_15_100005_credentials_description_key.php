<?php

use App\Models\HomepageSection;
use Illuminate\Database\Migrations\Migration;

// the credentials items keep their text under "description" (the key "text" clashed with the Community section's rich editor in the admin form)
return new class extends Migration
{
    public function up(): void
    {
        foreach (HomepageSection::where('type', 'credentials')->get() as $s) {
            $d = (array) $s->data;
            $d['items'] = collect($d['items'] ?? [])->map(function ($i) {
                if (array_key_exists('text', $i)) {
                    $i['description'] = is_string($i['text']) ? $i['text'] : '';
                    unset($i['text']);
                }

                return $i;
            })->all();
            $s->data = $d;
            $s->saveQuietly();
        }
        \App\Support\FrontendCache::home();
    }
};
