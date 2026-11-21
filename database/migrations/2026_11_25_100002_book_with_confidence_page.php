<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/** The /book-with-confidence/ page (template "Book with confidence"), filled with the wording of the current website (database/seeders/data/book-with-confidence.json). */
return new class extends Migration
{
    public function up(): void
    {
        $d = json_decode((string) file_get_contents(database_path('seeders/data/book-with-confidence.json')), true) ?: [];
        Page::firstOrCreate(['slug' => 'book-with-confidence'], [
            'title' => 'Book with Confidence',
            'template' => 'book-with-confidence',
            'status' => 'published',
            'seo' => ['title' => 'Book with Confidence | Ace the Himalaya', 'description' => 'Guaranteed departures, lifetime deposit protection, flexible payment options, a price lock guarantee and 24/7 support when you book with Ace the Himalaya.'],
            'sections' => ['lead' => $d['lead'] ?? '', 'promises' => $d['promises'] ?? [], 'faqs' => $d['faqs'] ?? [], 'reasons' => $d['reasons'] ?? [], 'faq_show' => true, 'why_show' => true],
        ]);
    }

    public function down(): void
    {
        Page::where('slug', 'book-with-confidence')->forceDelete();
    }
};
