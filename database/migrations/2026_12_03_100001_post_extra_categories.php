<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** An article can also belong to other categories than its main one (shown on the category pages of all of them). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_post_category', function (Blueprint $t) {
            $t->id();
            $t->foreignId('post_id')->constrained()->cascadeOnDelete();
            $t->foreignId('post_category_id')->constrained()->cascadeOnDelete();
            $t->unique(['post_id', 'post_category_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_post_category');
    }
};
