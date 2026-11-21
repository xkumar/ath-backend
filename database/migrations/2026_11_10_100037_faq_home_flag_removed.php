<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The home page FAQ is written inside its home page section now, so FAQs no longer carry a "show on home" flag. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('faqs', 'show_on_home')) {
            Schema::table('faqs', fn (Blueprint $t) => $t->dropColumn('show_on_home'));
        }
    }

    public function down(): void
    {
    }
};
