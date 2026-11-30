<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The packing categories are named as in the revised packing list (Site settings list, every trip's items and its category notes).
 * Head, Upper Body and Other Essentials already match.
 */
return new class extends Migration {
    /** old name (lower case) => name in the revised list */
    private const NAMES = [
        'general' => 'General (Essential Gear)',
        'lower body' => 'Lower Body Clothing',
        'hands' => 'Hand',
        'feet' => 'Footwear',
        'undergarments' => 'Undergarments and Sleeping Clothes',
        'first aid kits and medications' => 'Personal First Aid and Toiletries',
        'optional' => 'Optional Items',
    ];

    private function rename(string $name): string
    {
        return self::NAMES[strtolower(trim($name))] ?? $name;
    }

    public function up(): void
    {
        $row = DB::table('settings')->where('key', 'packing_categories')->value('value');
        if ($row) {
            $list = array_map(fn ($c) => is_array($c) ? ['name' => $this->rename((string) ($c['name'] ?? ''))] + $c : $this->rename((string) $c), json_decode($row, true) ?: []);
            DB::table('settings')->where('key', 'packing_categories')->update(['value' => json_encode($list), 'updated_at' => now()]);
        }

        foreach (DB::table('packing_items')->distinct()->pluck('category') as $old) {
            if (($new = $this->rename($old)) !== $old) {
                DB::table('packing_items')->where('category', $old)->update(['category' => $new]);
            }
        }

        foreach (DB::table('trips')->whereNotNull('packing_notes')->get(['id', 'packing_notes']) as $t) {
            $out = [];
            foreach (json_decode($t->packing_notes, true) ?: [] as $k => $v) {
                $out[$this->rename((string) $k)] = $v;
            }
            DB::table('trips')->where('id', $t->id)->update(['packing_notes' => json_encode($out)]);
        }
    }

    public function down(): void
    {
    }
};
