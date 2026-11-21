<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/** The video reviews page is a normal page in Pages (template "Video reviews"), so its texts are edited there. */
return new class extends Migration
{
    public function up(): void
    {
        Page::firstOrCreate(['slug' => 'video-reviews'], [
            'title' => 'Video reviews',
            'template' => 'video-reviews',
            'status' => 'published',
            'sections' => ['cta_show' => true],
            'seo' => ['title' => 'Video reviews | Ace the Himalaya', 'description' => 'Hear from travellers in their own words, filmed on the trail and after their trips.'],
        ]);
    }

    public function down(): void
    {
        Page::where('slug', 'video-reviews')->forceDelete();
    }
};
