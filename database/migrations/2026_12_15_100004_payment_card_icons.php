<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // the card logos under the order summary of the booking form (Visa, Mastercard, American Express, UnionPay)
    private const NAMES = ['pay-visa', 'pay-mastercard', 'pay-amex', 'pay-unionpay'];

    public function up(): void
    {
        if (! is_file($path = resource_path('icons.json'))) {
            return;
        }
        $icons = (array) json_decode((string) file_get_contents($path), true);
        foreach (self::NAMES as $name) {
            if ($icon = $icons['brand-'.$name] ?? null) {
                DB::table('icons')->insertOrIgnore([
                    'set' => 'brand', 'name' => $name, 'label' => $icon['label'], 'view_box' => $icon['viewBox'], 'body' => $icon['body'],
                    'is_builtin' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
        \App\Support\IconRegistry::forget();
    }

    public function down(): void
    {
        DB::table('icons')->where('set', 'brand')->whereIn('name', self::NAMES)->delete();
        \App\Support\IconRegistry::forget();
    }
};
