<?php

use App\Models\Setting;
use App\Support\ActivityTypes;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        if (! Setting::where('key', 'day_activity_types')->exists()) {
            Setting::create(['key' => 'day_activity_types', 'value' => ActivityTypes::DEFAULTS]);
        }
    }

    public function down(): void
    {
        Setting::where('key', 'day_activity_types')->delete();
    }
};
