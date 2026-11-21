<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private function get(string $key): mixed
    {
        $v = DB::table('settings')->where('key', $key)->value('value');

        return $v === null ? null : json_decode($v, true);
    }

    private function put(string $key, mixed $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => json_encode($value), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function up(): void
    {
        // one phone number becomes the first landline
        if (filled($phone = $this->get('phone')) && $this->get('landlines') === null) {
            $this->put('landlines', [$phone]);
        }
        // the 24/7 emergency line becomes the SOS mobile number
        if (filled($sos = $this->get('emergency_phone')) && $this->get('sos_mobile') === null) {
            $this->put('sos_mobile', $sos);
        }
        // one Facebook link
        if (filled($fb = $this->get('facebook_page')) && $this->get('facebook') === null) {
            $this->put('facebook', $fb);
        }

        // "Recommended by 99%" is fixed text now
        DB::table('settings')->whereIn('key', ['phone', 'emergency_phone', 'facebook_page', 'facebook_group', 'tripadvisor_recommend_percent'])->delete();
    }

    public function down(): void
    {
    }
};
