<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The comparison is written inside its home page section now; the separate "Comparison Blocks" tables go away. */
return new class extends Migration
{
    public function up(): void
    {
        $section = DB::table('homepage_sections')->where('type', 'comparison')->first();
        if ($section && Schema::hasTable('comparison_blocks')) {
            $data = json_decode($section->data ?? '[]', true) ?: [];
            $block = DB::table('comparison_blocks')->find($data['comparison_block_id'] ?? 0);
            if ($block) {
                $rows = [];
                foreach (DB::table('comparison_features')->where('comparison_block_id', $block->id)->orderBy('sort')->get() as $f) {
                    $rows[(int) $f->id] = ['id' => 'r'.$f->id, 'label' => $f->label];
                }
                $options = [];
                foreach (DB::table('comparison_options')->where('comparison_block_id', $block->id)->orderBy('sort')->get() as $o) {
                    $values = [];
                    foreach (DB::table('comparison_values')->where('comparison_option_id', $o->id)->get() as $v) {
                        if (isset($rows[(int) $v->comparison_feature_id])) {
                            $values[] = ['row' => $rows[(int) $v->comparison_feature_id]['id'], 'included' => (bool) $v->included, 'text' => $v->text];
                        }
                    }
                    // keep the values in the order of the rows
                    usort($values, fn ($a, $b) => array_search($a['row'], array_column($rows, 'id')) <=> array_search($b['row'], array_column($rows, 'id')));
                    $options[] = ['trip_id' => $o->trip_id, 'label' => $o->label, 'best_for' => $o->best_for, 'badge' => $o->badge, 'values' => $values];
                }
                unset($data['comparison_block_id']);
                $data += ['heading' => $block->heading, 'intro' => $block->intro, 'rows' => array_values($rows), 'options' => $options];
                DB::table('homepage_sections')->where('id', $section->id)->update(['data' => json_encode($data)]);
            }
        }
        foreach (['comparison_values', 'comparison_options', 'comparison_features', 'comparison_blocks'] as $t) {
            Schema::dropIfExists($t);
        }
    }

    public function down(): void
    {
    }
};
