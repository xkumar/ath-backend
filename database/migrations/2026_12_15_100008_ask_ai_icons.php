<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // the chatbot logos of the footer's "Ask AI about us" row
    private const NAMES = ['ai-chatgpt', 'ai-gemini', 'ai-claude', 'ai-perplexity', 'ai-copilot', 'ai-grok'];

    public function up(): void
    {
        $icons = (array) json_decode((string) file_get_contents(resource_path('icons.json')), true);
        foreach (self::NAMES as $name) {
            if (! $icon = $icons["brand-{$name}"] ?? null) {
                continue;
            }
            DB::table('icons')->insertOrIgnore([
                'set' => 'brand', 'name' => $name, 'label' => $icon['label'], 'view_box' => $icon['viewBox'], 'body' => $icon['body'],
                'is_builtin' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        \App\Support\IconRegistry::forget();
    }

    public function down(): void
    {
        DB::table('icons')->where('set', 'brand')->whereIn('name', self::NAMES)->delete();
        \App\Support\IconRegistry::forget();
    }
};
