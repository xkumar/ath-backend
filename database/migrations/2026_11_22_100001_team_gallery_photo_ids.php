<?php

use App\Models\TeamMember;
use Illuminate\Database\Migrations\Migration;

/** A team gallery keeps its pictures as one list of ids (picked and reordered like the trip's Photos tab), not as a repeater of single pictures. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (TeamMember::withTrashed()->whereNotNull('galleries')->get() as $m) {
            $g = collect($m->galleries)->map(function ($g) {
                if (! isset($g['photo_ids'])) {
                    $g['photo_ids'] = collect($g['photos'] ?? [])->pluck('media_id')->filter()->values()->all();
                }
                unset($g['photos']);

                return $g;
            })->all();
            $m->forceFill(['galleries' => $g])->saveQuietly();
        }
    }

    public function down(): void
    {
    }
};
