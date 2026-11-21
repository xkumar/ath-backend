<?php

use App\Models\HomepageSection;
use Illuminate\Database\Migrations\Migration;

/** The destination tiles of the home page have no "label" field any more: remove what was saved in it. */
return new class extends Migration
{
    public function up(): void
    {
        $section = HomepageSection::where('type', 'destinations')->first();
        if (! $section || empty(($section->data ?? [])['tiles'])) {
            return;
        }
        $data = $section->data;
        $data['tiles'] = collect($data['tiles'])->map(fn ($t) => collect($t)->except('label')->all())->values()->all();
        $section->update(['data' => $data]);
    }

    public function down(): void {}
};
