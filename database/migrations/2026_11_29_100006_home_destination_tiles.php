<?php

use App\Models\Destination;
use App\Models\HomepageSection;
use Illuminate\Database\Migrations\Migration;

/** The destination tiles of the home page can be chosen in the admin (destination, picture): fill the list with the tiles shown now, so there is something to change. */
return new class extends Migration
{
    public function up(): void
    {
        $section = HomepageSection::where('type', 'destinations')->first();
        if (! $section || ! empty(($section->data ?? [])['tiles'])) {
            return;
        }
        $tiles = Destination::where('is_active', true)->whereNotNull('hero_media_id')->orderBy('sort')->orderBy('id')->get()
            ->map(fn ($d) => ['destination_id' => $d->id, 'image' => $d->hero_media_id])->values()->all();
        $section->update(['data' => array_merge($section->data ?? [], ['tiles' => $tiles])]);
    }

    public function down(): void {}
};
