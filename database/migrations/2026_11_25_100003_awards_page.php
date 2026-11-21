<?php

use App\Models\Page;
use App\Support\MediaImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/** The /awards/ page (template "Awards and achievements") with the awards, local awards and letters of appreciation of the current website (database/seeders/data/awards.json and the pictures beside it). */
return new class extends Migration
{
    public function up(): void
    {
        $src = database_path('seeders/data/awards');
        $d = json_decode((string) file_get_contents(database_path('seeders/data/awards.json')), true) ?: [];
        $import = function (string $file, string $text) use ($src) {
            Storage::disk('public')->put('awards/'.$file, File::get($src.'/'.$file));

            return MediaImporter::fromPath('awards/'.$file, $text)?->id;
        };
        $many = fn (array $files, string $text) => collect($files)->map(fn ($f) => $import($f, $text))->filter()->values()->all();

        $awards = collect($d['awards'] ?? [])->map(fn ($a) => [
            'label' => $a['label'], 'title' => $a['title'], 'text' => $a['text'], 'featured' => $a['featured'], 'photo_ids' => $many($a['files'], $a['title']),
        ])->all();
        $local = collect($d['local']['files'] ?? [])->map(fn ($f, $i) => $import($f, $d['local']['names'][$i] ?? 'Local award'))->filter()->values()->all();
        $community = collect($d['community']['files'] ?? [])->map(fn ($f, $i) => $import($f, $d['community']['names'][$i] ?? 'Letter of appreciation'))->filter()->values()->all();

        Page::firstOrCreate(['slug' => 'awards'], [
            'title' => 'Awards and Achievements',
            'template' => 'awards',
            'status' => 'published',
            'seo' => ['title' => 'Awards and Achievements | Ace the Himalaya', 'description' => 'Tripadvisor Travelers’ Choice Best of the Best 2022, 2024, 2025 and 2026, Travelife certification, local TAAN and NMA awards and letters of appreciation.'],
            'sections' => [
                'lead' => $d['lead'] ?? '', 'awards' => $awards,
                'local_show' => true, 'local_label' => $d['local']['label'] ?? '', 'local_text' => $d['local']['text'] ?? '', 'local_photo_ids' => $local,
                'community_show' => true, 'community_text' => $d['community']['text'] ?? '', 'community_photo_ids' => $community,
            ],
        ]);
    }

    public function down(): void
    {
        Page::where('slug', 'awards')->forceDelete();
    }
};
