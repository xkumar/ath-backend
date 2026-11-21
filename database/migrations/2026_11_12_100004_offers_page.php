<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/** The /offers/ page (template "Offers"): the offers running now and their trips. */
return new class extends Migration
{
    public function up(): void
    {
        Page::firstOrCreate(['slug' => 'offers'], [
            'title' => 'Offers',
            'template' => 'offers',
            'status' => 'published',
            'sections' => [],
            'seo' => ['title' => 'Offers | Ace the Himalaya', 'description' => 'Save on selected treks and tours while these offers run.'],
        ]);
    }

    public function down(): void
    {
        Page::where('slug', 'offers')->forceDelete();
    }
};
