<?php

use App\Models\Page;
use App\Support\MediaImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/** The /our-fleets/ page (template "Our fleets") with the seven pictures of the current website (database/seeders/data/fleet). */
return new class extends Migration
{
    public function up(): void
    {
        $src = database_path('seeders/data/fleet');
        $meta = json_decode((string) file_get_contents($src.'/meta.json'), true) ?: [];
        $import = function (string $file, string $alt) use ($src) {
            Storage::disk('public')->put('fleet/'.$file, File::get($src.'/'.$file));

            return MediaImporter::fromPath('fleet/'.$file, $alt);
        };

        $photoIds = collect($meta)->map(fn ($f) => $import('fleet-'.$f['n'].'.webp', $f['alt'])?->id)->filter()->values()->all();

        Page::firstOrCreate(['slug' => 'our-fleets'], [
            'title' => 'Our Fleets',
            'template' => 'fleets',
            'status' => 'published',
            'seo' => ['title' => 'Our Fleets | Ace the Himalaya', 'description' => 'Ace the Himalaya runs its own modern, well-maintained vehicles with experienced drivers, in association with Ace Transport.'],
            'sections' => ['photo_ids' => $photoIds],
        ]);
    }

    public function down(): void
    {
        Page::where('slug', 'our-fleets')->forceDelete();
    }
};
