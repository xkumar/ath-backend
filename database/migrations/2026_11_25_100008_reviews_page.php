<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/** The /reviews/ page (template "Customer reviews"). The texts are the defaults of the template; the reviews come from Reviews & Trust > Reviews. */
return new class extends Migration
{
    public function up(): void
    {
        Page::firstOrCreate(['slug' => 'reviews'], [
            'title' => 'Customer Reviews',
            'template' => 'reviews',
            'status' => 'published',
            'seo' => ['title' => 'Customer Reviews | Ace the Himalaya', 'description' => 'Reviews of Ace the Himalaya from Tripadvisor, Google, Trustpilot and Exped Review.'],
            'sections' => ['summary_show' => true, 'platforms_show' => true, 'cta_show' => true],
        ]);
    }

    public function down(): void
    {
        Page::where('slug', 'reviews')->forceDelete();
    }
};
