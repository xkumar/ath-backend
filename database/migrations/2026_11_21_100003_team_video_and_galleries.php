<?php

use App\Models\TeamMember;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Intro video (toggle + YouTube code), several galleries (each with its own text), and chip icons stored by their full icon name ("chip-award"). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('team_members', function (Blueprint $t) {
            $t->boolean('has_video')->default(false);
            $t->string('video_code')->nullable();
            $t->json('galleries')->nullable();
        });

        foreach (TeamMember::withTrashed()->get() as $m) {
            $galleries = ($m->getRawOriginal('gallery') || $m->gallery_intro) ? [['title' => 'Photos', 'intro' => $m->gallery_intro, 'photos' => is_string($m->gallery) ? (json_decode($m->gallery, true) ?? []) : ($m->gallery ?? [])]] : [];
            $chips = collect($m->chips ?? [])->map(fn ($c) => ['text' => $c['text'] ?? '', 'icon' => ($c['icon'] ?? null) && ! str_starts_with($c['icon'], 'chip-') ? 'chip-'.$c['icon'] : ($c['icon'] ?? null)])->all();
            $m->forceFill(['galleries' => $galleries, 'chips' => $chips])->saveQuietly();
        }

        Schema::table('team_members', function (Blueprint $t) {
            $t->dropColumn(['gallery', 'gallery_intro']);
        });
    }

    public function down(): void
    {
        Schema::table('team_members', function (Blueprint $t) {
            $t->longText('gallery_intro')->nullable();
            $t->json('gallery')->nullable();
            $t->dropColumn(['has_video', 'video_code', 'galleries']);
        });
    }
};
