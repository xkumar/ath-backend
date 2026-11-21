<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $t) {
            $t->string('highlights_title')->nullable();
            $t->string('overview_title')->nullable();
            $t->longText('highlights_html')->nullable();
        });

        // the old list of plain sentences becomes a bullet list
        foreach (DB::table('trips')->whereNotNull('highlights')->get(['id', 'highlights']) as $row) {
            $list = json_decode($row->highlights, true) ?: [];
            $html = $list ? '<ul>'.implode('', array_map(fn ($h) => '<li>'.e($h).'</li>', $list)).'</ul>' : null;
            DB::table('trips')->where('id', $row->id)->update(['highlights_html' => $html]);
        }

        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn('highlights'));
        Schema::table('trips', fn (Blueprint $t) => $t->renameColumn('highlights_html', 'highlights'));
    }

    public function down(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn(['highlights_title', 'overview_title']));
    }
};
