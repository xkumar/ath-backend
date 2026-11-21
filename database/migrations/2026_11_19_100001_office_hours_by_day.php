<?php

use App\Models\Setting;
use App\Support\OfficeHours;
use Illuminate\Database\Migrations\Migration;

/** Office hours become one row per day (Site settings > Head office). The old single line of text stays only as an optional note. */
return new class extends Migration
{
    public function up(): void
    {
        Setting::firstOrCreate(['key' => 'office_hours_week'], ['value' => OfficeHours::defaults()]);

        $old = Setting::where('key', 'office_hours')->first();
        // a plain "10:00 AM to 6:00 PM" is now covered by the table; anything else (for example a holiday note) is kept as the note
        if ($old && is_string($old->value) && preg_match('/^\s*\d{1,2}[:.]\d{2}.*\d{1,2}[:.]\d{2}[^a-z]*(am|pm)?\s*(,?\s*closed.*)?$/i', $old->value)) {
            $old->update(['value' => '']);
        }
    }

    public function down(): void
    {
        Setting::where('key', 'office_hours_week')->delete();
    }
};
