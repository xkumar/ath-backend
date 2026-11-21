<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/** The /blog/ landing page (template "Blog"). */
return new class extends Migration
{
    public function up(): void
    {
        Page::firstOrCreate(['slug' => 'blog'], [
            'title' => 'Blog',
            'template' => 'blog',
            'status' => 'published',
            'sections' => [],
            'seo' => ['title' => 'Blog from the Himalayas | Ace the Himalaya', 'description' => 'Trek guides, seasons, safety and stories from our guides and travellers in Nepal, Bhutan and Tibet.'],
        ]);
    }

    public function down(): void
    {
        Page::where('slug', 'blog')->forceDelete();
    }
};
