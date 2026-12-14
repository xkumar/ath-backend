<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/** The advert page /everest-base-camp-trek-ad/ (template "Ad landing page"), the same address as on the old site. */
return new class extends Migration
{
    public function up(): void
    {
        Page::firstOrCreate(['slug' => 'everest-base-camp-trek-ad'], [
            'title' => 'Everest Base Camp Trek ad',
            'template' => 'ad-landing',
            'status' => 'published',
            'seo' => ['title' => 'Everest Base Camp Trek - 14 Days | Ace the Himalaya', 'description' => 'Ask us about the 14 day Everest Base Camp Trek and send an inquiry to our team in Kathmandu.', 'noindex' => true],
            'sections' => \App\Support\PageTemplates\AdLandingTemplate::DEFAULTS,
        ]);
    }

    public function down(): void
    {
        Page::where('slug', 'everest-base-camp-trek-ad')->forceDelete();
    }
};
