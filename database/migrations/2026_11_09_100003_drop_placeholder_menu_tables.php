<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/** The menu tables come from the menu builder plugin; the first placeholder versions were never used. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('menu_items');
        Schema::dropIfExists('menus');
    }

    public function down(): void
    {
        // Intentionally empty: the plugin's migration owns these tables now.
    }
};
