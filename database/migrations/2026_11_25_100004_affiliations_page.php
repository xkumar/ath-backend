<?php

use App\Models\Page;
use App\Support\MediaImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/** The /affiliations/ page (template "Affiliations") with the 15 organisations of the current website (database/seeders/data/affiliations.json and the logos in data/affil). */
return new class extends Migration
{
    public function up(): void
    {
        $d = json_decode((string) file_get_contents(database_path('seeders/data/affiliations.json')), true) ?: [];
        $items = collect($d['items'] ?? [])->map(function ($i) {
            Storage::disk('public')->put('affiliations/'.$i['file'], File::get(database_path('seeders/data/affil/'.$i['file'])));

            return ['name' => $i['name'], 'logo' => MediaImporter::fromPath('affiliations/'.$i['file'], $i['name'].' logo')?->id, 'description' => $i['html']];
        })->all();

        Page::firstOrCreate(['slug' => 'affiliations'], [
            'title' => 'Affiliation',
            'template' => 'affiliations',
            'status' => 'published',
            'seo' => ['title' => 'Affiliation | Ace the Himalaya', 'description' => 'Ace the Himalaya is associated with national and international organizations in travel and tourism, including Travelife, ATTA, NMA, TAAN, NTB, KEEP, PATA and more.'],
            'sections' => ['lead' => $d['lead'] ?? '', 'items' => $items],
        ]);
    }

    public function down(): void
    {
        Page::where('slug', 'affiliations')->forceDelete();
    }
};
