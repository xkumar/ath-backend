<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** A trip is Draft or Published; Trashed is the trash (deleted_at). The old "Archived" state becomes Draft: not shown on the website either way. */
return new class extends Migration {
    public function up(): void
    {
        DB::table('trips')->where('status', 'archived')->update(['status' => 'draft']);
    }

    public function down(): void
    {
    }
};
