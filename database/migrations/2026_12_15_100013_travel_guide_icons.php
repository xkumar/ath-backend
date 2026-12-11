<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // The line icons of the travel guide (as on the old site): add them to the icon library and put them on the topics that match
    public function up(): void
    {
        $icons = (array) json_decode((string) file_get_contents(resource_path('icons.json')), true);
        foreach ($icons as $name => $icon) {
            if ($icon['set'] === 'guide') {
                DB::table('icons')->insertOrIgnore(['set' => 'guide', 'name' => substr($name, 6), 'label' => $icon['label'], 'view_box' => $icon['viewBox'], 'body' => $icon['body'], 'is_builtin' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        \App\Support\IconRegistry::forget();

        // words in a topic's title => icon; the first match wins, a topic that matches nothing keeps the icon it has
        $match = ['festival' => 'festival', 'best time' => 'season', 'etiquette|culture' => 'culture', 'currency|money|payment|tipping' => 'money', 'cost|budget' => 'budget', 'visa|permit|entry' => 'visa',
            'food|accommodation' => 'food', 'transport|getting around' => 'transport', 'health|safety|insurance' => 'safety', 'communication|internet|\\bsim\\b' => 'internet', 'shopping' => 'shopping'];
        foreach (DB::table('destinations')->whereNotNull('guide')->get(['id', 'guide']) as $d) {
            $topics = json_decode($d->guide, true);
            if (! is_array($topics)) {
                continue;
            }
            foreach ($topics as &$topic) {
                $title = html_entity_decode(strip_tags((string) ($topic['title'] ?? '')));
                foreach ($match as $words => $icon) {
                    if (preg_match("/({$words})/i", $title)) {
                        $topic['icon'] = "guide-{$icon}";
                        break;
                    }
                }
            }
            unset($topic);
            DB::table('destinations')->where('id', $d->id)->update(['guide' => json_encode($topics)]);
        }
    }

    public function down(): void
    {
        DB::table('icons')->where('set', 'guide')->delete();
        \App\Support\IconRegistry::forget();
    }
};
