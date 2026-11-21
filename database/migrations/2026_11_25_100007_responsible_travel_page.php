<?php

use App\Models\MenuItem;
use App\Models\Page;
use App\Support\MediaImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * The /responsible-travel/ page (template "Responsible travel"), the page that was called CSI, with the wording and pictures of the
 * current website (database/seeders/data/responsible-travel.json and the pictures in data/responsible). Menu entries "CSI" become "Responsible Travel".
 */
return new class extends Migration
{
    public function up(): void
    {
        $d = json_decode((string) file_get_contents(database_path('seeders/data/responsible-travel.json')), true) ?: [];
        $cards = collect($d['cards'] ?? [])->map(function ($c) {
            Storage::disk('public')->put('responsible/'.$c['file'], File::get(database_path('seeders/data/responsible/'.$c['file'])));

            return ['title' => $c['title'], 'text' => $c['text'], 'photo' => MediaImporter::fromPath('responsible/'.$c['file'], $c['title'])?->id, 'link_url' => $c['file'] === 'responsible.webp' ? '/sustainability-policy/' : null];
        })->all();

        Page::firstOrCreate(['slug' => 'responsible-travel'], [
            'title' => 'Responsible Travel',
            'template' => 'responsible-travel',
            'status' => 'published',
            'seo' => ['title' => 'Responsible Travel | Ace the Himalaya', 'description' => 'How Ace the Himalaya travels and gives back responsibly: child sponsorship, relief work, fair work for guides and porters, river clean-ups and voluntourism.'],
            'sections' => ['lead' => $d['lead'] ?? '', 'text' => $d['text'] ?? '', 'cards' => $cards],
        ]);

        // wherever the menus said "CSI"
        MenuItem::where('url', '/csi/')->update(['title' => 'Responsible Travel', 'url' => '/responsible-travel/']);
        \App\Support\FrontendCache::menus();
    }

    public function down(): void
    {
        Page::where('slug', 'responsible-travel')->forceDelete();
        MenuItem::where('url', '/responsible-travel/')->update(['title' => 'CSI', 'url' => '/csi/']);
    }
};
