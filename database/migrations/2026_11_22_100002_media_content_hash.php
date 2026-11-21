<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** A fingerprint of every file in the media library: an import that meets the same picture again reuses it instead of adding a second copy. */
return new class extends Migration {
    public function up(): void
    {
        $table = config('curator.table_name', 'curator');
        if (! Schema::hasColumn($table, 'content_hash')) {
            Schema::table($table, function (Blueprint $t) {
                $t->char('content_hash', 40)->nullable()->index();
                $t->string('source_url', 500)->nullable();
            });
        }

        DB::table($table)->whereNull('content_hash')->orderBy('id')->chunkById(200, function ($rows) use ($table) {
            foreach ($rows as $m) {
                $disk = Storage::disk($m->disk ?: 'public');
                if ($m->path && $disk->exists($m->path)) {
                    DB::table($table)->where('id', $m->id)->update(['content_hash' => sha1_file($disk->path($m->path))]);
                }
            }
        });
    }

    public function down(): void
    {
        $table = config('curator.table_name', 'curator');
        Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['content_hash', 'source_url']));
    }
};
