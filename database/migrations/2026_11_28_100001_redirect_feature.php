<?php

use App\Models\Redirect;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Redirects (Website > Redirects): a note on each rule, the list of addresses that visitors found missing (Website > Broken links),
 * and the old WordPress addresses whose new place is certain.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('redirects', fn (Blueprint $t) => $t->string('note', 300)->nullable()->after('is_active'));

        Schema::create('not_found_logs', function (Blueprint $t) {
            $t->id();
            $t->string('path', 300)->unique();
            $t->unsignedInteger('hits')->default(1);
            $t->string('referrer', 300)->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamps();
        });

        $old = ['note' => 'Old WordPress address'];
        foreach ([
            '/csi/' => '/responsible-travel/',
            '/sign-up-for-newsletter/' => '/newsletter/',
            '/company/about-us/' => '/about-us/',
            '/region/everest-region/' => '/everest-region-treks/',
            '/region/annapurna-region/' => '/annapurna-region-treks/',
            '/nepal/trekking-in-nepal/' => '/trekking-in-nepal/',
            '/nepal/climbing-and-expedition-in-nepal/' => '/climbing-and-expedition-in-nepal/',
            '/nepal/cultural-tour-sightseeing-nepal/' => '/cultural-tour-sightseeing-in-nepal/',
            '/nepal/mountain-biking-nepal/' => '/mountain-biking-in-nepal/',
            '/nepal/luxury-treks-nepal/' => '/luxury-treks-in-nepal/',
            '/nepal/luxury-tours-nepal/' => '/luxury-tours-in-nepal/',
            '/nepal/day-trips-nepal/' => '/day-trips-in-nepal/',
            '/nepal/voluntourism-nepal/' => '/voluntourism-in-nepal/',
            '/nepal/extend-your-trip/' => '/extend-your-trip-in-nepal/',
            '/nepal/other-activities/' => '/other-activities-in-nepal/',
        ] as $from => $to) {
            Redirect::firstOrCreate(['from_path' => $from], ['to_path' => $to, 'status_code' => 301] + $old);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('not_found_logs');
        Schema::table('redirects', fn (Blueprint $t) => $t->dropColumn('note'));
    }
};
