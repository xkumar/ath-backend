<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $setting = Setting::where('key', 'site_notes')->first();
        if (! $setting) {
            return;   // a fresh install: the settings seeder writes the notes
        }
        $notes = collect($setting->value)->map(fn ($n) => ($n['id'] ?? '') === 'helicopter-option' ? [...$n, 'icon' => 'heli'] : $n);
        if (! $notes->contains('id', 'pokhara-road-update')) {
            $notes->push([
                'id' => 'pokhara-road-update', 'title' => 'Pokhara Road Update', 'style' => 'warn', 'icon' => 'info', 'full' => true,
                'text' => '<p>Please be advised that extensive road construction between Kathmandu and Pokhara has resulted in increased traffic congestion and air pollution. As a result, the journey, typically taking around 6-7 hours, may now require approximately 8-9 hours. We appreciate your patience and understanding during this time. Alternatively, there is the option to take a 30 min flight from Kathmandu to Pokhara and vice versa. The cost for a one-way flight is USD 140 per person.</p>',
            ]);
        }
        $setting->value = $notes->values()->all();
        $setting->save();
    }

    public function down(): void
    {
    }
};
