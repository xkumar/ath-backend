<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A review or a video review can be assigned to several guides (team members). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_team_member', function (Blueprint $t) {
            $t->foreignId('review_id')->constrained()->cascadeOnDelete();
            $t->foreignId('team_member_id')->constrained()->cascadeOnDelete();
            $t->primary(['review_id', 'team_member_id']);
        });
        Schema::create('video_review_team_member', function (Blueprint $t) {
            $t->foreignId('video_review_id')->constrained()->cascadeOnDelete();
            $t->foreignId('team_member_id')->constrained()->cascadeOnDelete();
            $t->primary(['video_review_id', 'team_member_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_review_team_member');
        Schema::dropIfExists('review_team_member');
    }
};
