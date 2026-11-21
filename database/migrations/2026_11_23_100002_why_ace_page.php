<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/** The /why-ace/ page (template "Why Ace?"), filled with the 19 reasons of the current website. The text is in database/seeders/data/why-ace.json (made from the mockup by tools/export_why_ace.py). */
return new class extends Migration
{
    public function up(): void
    {
        $reasons = json_decode((string) file_get_contents(database_path('seeders/data/why-ace.json')), true) ?: [];
        Page::firstOrCreate(['slug' => 'why-ace'], [
            'title' => 'Why Ace?',
            'template' => 'why-ace',
            'status' => 'published',
            'seo' => ['title' => 'Why Ace? 19 Reasons to Choose Ace the Himalaya', 'description' => 'Why choose Ace the Himalaya for your next adventure: local Himalayan experts, a high standard of safety, guaranteed departures, responsible travel and 15 more reasons.'],
            'sections' => ['reasons' => $reasons, 'video_url' => 'https://www.youtube.com/watch?v=DLVoMDgKpdo', 'cta_show' => true],
        ]);
    }

    public function down(): void
    {
        Page::where('slug', 'why-ace')->forceDelete();
    }
};
