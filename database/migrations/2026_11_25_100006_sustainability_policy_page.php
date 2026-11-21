<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/** The /sustainability-policy/ page (template "Policy page") with the text of the current website as one body (database/seeders/data/sustainability-policy.json, taken from the live page). */
return new class extends Migration
{
    public function up(): void
    {
        $secs = json_decode((string) file_get_contents(database_path('seeders/data/sustainability-policy.json')), true)['sections'] ?? [];
        $body = collect($secs)->map(function ($s) {
            $h = $s['html'];
            $h = preg_replace('#<a href="https://www\.acethehimalaya\.com/\?page_id=[^"]*">(.*?)</a>#', '$1', $h);   // a link to a page that is not published
            $h = str_replace('<a href="https://travelife.info/travelers">', '<a href="https://travelife.info/travelers" target="_blank" rel="noopener noreferrer">', $h);

            return '<h2>'.e($s['title']).'</h2>'.$h;
        })->implode("\n");

        Page::firstOrCreate(['slug' => 'sustainability-policy'], [
            'title' => 'Sustainability Policy',
            'template' => 'policy',
            'status' => 'published',
            'seo' => ['title' => 'Sustainability Policy | Ace the Himalaya', 'description' => 'Our sustainability policy: principles and core values, sustainability management, office operations and our Travelife Certified recognition.'],
            'sections' => ['body' => $body],
        ]);
    }

    public function down(): void
    {
        Page::where('slug', 'sustainability-policy')->forceDelete();
    }
};
