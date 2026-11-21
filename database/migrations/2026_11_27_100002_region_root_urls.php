<?php

use App\Models\Region;
use App\Models\Slug;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Str;

/** Regions move from /region/everest-region/ to the root, /everest-region-treks/: the slug gets "-treks" and joins the shared URL registry. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (Region::withTrashed()->get() as $r) {
            if (! Str::endsWith($r->slug, '-treks') && ! Slug::where('slug', $r->slug.'-treks')->exists()) {
                $r->slug = $r->slug.'-treks';
            }
            $r->save();   // the model keeps the URL registry in step
        }
    }

    public function down(): void
    {
        foreach (Region::withTrashed()->get() as $r) {
            $r->slug = Str::beforeLast($r->slug, '-treks');
            $r->save();
        }
    }
};
