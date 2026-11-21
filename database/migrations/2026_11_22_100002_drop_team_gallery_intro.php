<?php

use App\Models\TeamMember;
use Illuminate\Database\Migrations\Migration;

/** A team gallery has no text above its photos any more. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (TeamMember::withTrashed()->whereNotNull('galleries')->get() as $m) {
            $g = collect($m->galleries)->map(function ($g) {
                unset($g['intro']);

                return $g;
            })->all();
            $m->forceFill(['galleries' => $g])->saveQuietly();
        }
    }

    public function down(): void
    {
    }
};
