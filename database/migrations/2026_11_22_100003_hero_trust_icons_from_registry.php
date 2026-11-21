<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The trust bar of the home page hero picks its icons from the Icons section now: "summit" is saved as "hero-summit" so the picker shows it. */
return new class extends Migration {
    public function up(): void
    {
        foreach (DB::table('homepage_sections')->where('type', 'hero')->get(['id', 'data']) as $row) {
            $data = json_decode($row->data, true);
            if (! is_array($data) || empty($data['trust'])) {
                continue;
            }
            $data['trust'] = array_map(function ($t) {
                $icon = trim((string) ($t['icon'] ?? ''));
                $t['icon'] = $icon === '' ? 'hero-check' : (str_contains($icon, '-') ? $icon : 'hero-'.$icon);   // it used to show a check when none was chosen

                return $t;
            }, $data['trust']);
            DB::table('homepage_sections')->where('id', $row->id)->update(['data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        }
    }

    public function down(): void
    {
        foreach (DB::table('homepage_sections')->where('type', 'hero')->get(['id', 'data']) as $row) {
            $data = json_decode($row->data, true);
            if (! is_array($data) || empty($data['trust'])) {
                continue;
            }
            $data['trust'] = array_map(function ($t) {
                $t['icon'] = preg_replace('/^hero-/', '', (string) ($t['icon'] ?? ''));

                return $t;
            }, $data['trust']);
            DB::table('homepage_sections')->where('id', $row->id)->update(['data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        }
    }
};
