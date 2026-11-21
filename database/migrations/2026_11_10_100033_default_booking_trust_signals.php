<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public const DEFAULTS = [
        ['id' => 'deposit-protection', 'text' => 'Lifetime Deposit Protection'],
        ['id' => 'price-lock', 'text' => 'Price Lock Guarantee'],
        ['id' => 'support-247', 'text' => '24/7 Support'],
        ['id' => 'licensed-guides', 'text' => 'Licensed & Insured Guides'],
    ];

    public function up(): void
    {
        $setting = Setting::firstOrNew(['key' => 'booking_trust_signals']);
        $existing = collect($setting->value ?: [])->keyBy('id');
        foreach (self::DEFAULTS as $d) {
            $existing[$d['id']] = $d;
        }
        $setting->value = $existing->values()->all();
        $setting->save();
        DB::table('trips')->update(['trust_signals' => json_encode(array_column(self::DEFAULTS, 'id'))]);
    }

    public function down(): void
    {
    }
};
