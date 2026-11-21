<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The post editor has one Categories field: every article's main category becomes its first entry in the list. */
return new class extends Migration
{
    public function up(): void
    {
        $rows = DB::table('posts')->whereNotNull('post_category_id')->orderBy('id')->get(['id', 'post_category_id']);
        foreach ($rows as $r) {
            if (! DB::table('post_post_category')->where('post_id', $r->id)->where('post_category_id', $r->post_category_id)->exists()) {
                // the main category goes first (a lower id than the others of that article)
                DB::table('post_post_category')->insert(['post_id' => $r->id, 'post_category_id' => $r->post_category_id]);
            }
        }
    }

    public function down(): void
    {
    }
};
