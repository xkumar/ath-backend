<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $t) {
            $t->string('price_note', 300)->nullable()->after('group_pricing');
            $t->json('trust_signals')->nullable()->after('price_note');
        });

        // the three points that were fixed text in the price card become the first signals, ticked on every trip
        $defaults = [
            ['id' => 'cancellation', 'text' => 'Free cancellation up to 20 days before departure'],
            ['id' => 'guides', 'text' => 'Local licensed guides, 24/7 support'],
            ['id' => 'deposit', 'text' => '{deposit}% deposit to secure your spot'],
        ];
        Setting::firstOrCreate(['key' => 'booking_trust_signals'], ['value' => $defaults]);
        DB::table('trips')->update(['trust_signals' => json_encode(array_column($defaults, 'id'))]);

        // the help video that was fixed in the page, for both booking providers until the real ones are added
        foreach ([
            'help_video_title' => 'Need help booking your trip?',
            'help_video_description' => 'Watch our step-by-step video guide.',
            'help_video_wetravel' => 'https://www.youtube.com/watch?v=55N4r6l9mvA',
            'help_video_hbl' => 'https://www.youtube.com/watch?v=55N4r6l9mvA',
        ] as $k => $v) {
            Setting::firstOrCreate(['key' => $k], ['value' => $v]);
        }
    }

    public function down(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn(['price_note', 'trust_signals']));
        Setting::whereIn('key', ['booking_trust_signals', 'help_video_title', 'help_video_description', 'help_video_wetravel', 'help_video_hbl'])->delete();
    }
};
