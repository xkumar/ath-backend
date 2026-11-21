<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/** The /contact-us/ page (template "Contact us") and its message form (Forms > Contact us). */
return new class extends Migration
{
    public function up(): void
    {
        (new \Database\Seeders\FormSeeder)->ensureContact();

        Page::firstOrCreate(['slug' => 'contact-us'], [
            'title' => 'Contact us',
            'template' => 'contact',
            'status' => 'published',
            'seo' => ['title' => 'Contact Ace the Himalaya | Kathmandu office, WhatsApp, phone and email', 'description' => 'Contact Ace the Himalaya in Kathmandu by WhatsApp, phone, email or form, or reach your nearest representative. 24/7 emergency support for travellers on a trip.'],
            'sections' => [
                'faqs' => [
                    ['question' => 'How fast will you reply?', 'answer' => 'Within one business day, usually much sooner. Our office hours are shown above.'],
                    ['question' => 'Can I call or WhatsApp instead?', 'answer' => 'Yes. WhatsApp is the fastest way to reach us. Use the buttons at the top of this page, or message the representative nearest to you.'],
                    ['question' => 'Is there a fee for asking about a trip?', 'answer' => 'No. Planning help and quotes are free, and there is no obligation to book.'],
                    ['question' => 'I am already on a trip and need help.', 'answer' => 'Use the 24/7 emergency numbers shown on this page.'],
                ],
            ],
        ]);
    }

    public function down(): void
    {
        Page::where('slug', 'contact-us')->forceDelete();
    }
};
