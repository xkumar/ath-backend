<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The "General" packing group keeps its original illustration (a picture file); the vector backpack drawn for the icon set is removed again. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('icons')->where(['set' => 'pack', 'name' => 'equipment-general'])->where('is_builtin', true)->delete();
        \App\Support\IconRegistry::forget();
    }

    public function down(): void
    {
    }
};
