<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const ICONS = ['accommodation' => 'accommodation', 'meal' => 'meals', 'transport' => 'transport', 'guide' => 'guide', 'permit' => 'permits', 'benefit' => 'benefits', 'admin' => 'admin'];

    public function up(): void
    {
        Schema::table('trips', function (Blueprint $t) {
            $t->json('inclusion_groups')->nullable();
            $t->string('exclusions_title')->nullable();
            $t->longText('exclusions')->nullable();
        });

        $li = fn ($items) => '<ul>'.collect($items)->map(fn ($x) => '<li>'.e($x).'</li>')->implode('').'</ul>';

        foreach (DB::table('trip_inclusions')->orderBy('sort')->get()->groupBy('trip_id') as $tripId => $rows) {
            $groups = $rows->where('kind', 'included')->groupBy(fn ($r) => $r->group_name ?: 'General')
                ->map(function ($items, $name) use ($li) {
                    $icon = 'accommodation';
                    foreach (self::ICONS as $word => $key) {
                        if (str_contains(strtolower($name), $word)) { $icon = $key; break; }
                    }

                    return ['name' => $name, 'icon' => $icon, 'items' => $li($items->pluck('text'))];
                })->values()->all();
            $ex = $rows->where('kind', 'excluded')->pluck('text');

            DB::table('trips')->where('id', $tripId)->update([
                'inclusion_groups' => json_encode($groups),
                'exclusions' => $ex->isNotEmpty() ? $li($ex) : null,
            ]);
        }

        Schema::dropIfExists('trip_inclusions');
    }

    public function down(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn(['inclusion_groups', 'exclusions_title', 'exclusions']));
    }
};
