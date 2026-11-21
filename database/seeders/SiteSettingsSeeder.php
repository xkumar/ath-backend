<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Support\MediaImporter;
use Illuminate\Database\Seeder;

/**
 * Site settings taken from the current Ace the Himalaya website: logo, experts, head office, SOS,
 * recommended-on logos, social links, review profiles and the CO2 badge. Safe to run again.
 * The images are copied to storage/app/public/site and registered in the media library.
 */
class SiteSettingsSeeder extends Seeder
{
    private function media(string $file, string $alt): ?int
    {
        return MediaImporter::fromPath('site/'.$file, $alt)?->id;
    }

    public function run(): void
    {
        $experts = [
            ['Sujan', 'expert-0.webp', 'NP', '985 1233710', true],
            ['Prem', 'expert-1.webp', 'NP', '985 1102225', true],
            ['Kathy', 'expert-2.webp', 'US', '877 306 0650', false],
            ['Melanie', 'expert-3.webp', 'CH', '76 566 2003', true],
            ['Abex', 'expert-4.webp', 'ID', '812 7016 0460', true],
            ['Sihyoung', 'expert-5.webp', 'KR', '10 9340 1692', true],
        ];

        $recommended = [
            ['Tripadvisor', 'rec-tripadvisor.svg', 'https://www.tripadvisor.com/Attraction_Review-g293890-d1957215-Reviews-Ace_the_Himalaya-Kathmandu_Kathmandu_Valley_Bagmati_Zone_Central_Region.html'],
            ['Google', 'rec-google.png', 'https://g.page/r/Car__Z_bLuY8EBM/'],
            ['Bookmundi', 'rec-bookmundi.jpg', 'https://www.bookmundi.com/companies/ace-holidays-pvt-ltd/c108'],
            ['MyRealTrip', 'rec-myrealtrip.png', 'https://www.myrealtrip.com/guides/105779'],
            ['Exped Review', 'rec-expedreview.png', 'https://www.expedreview.com/guide/ace-the-himalaya'],
        ];

        $values = [
            'site_logo' => $this->media('ace-logo.svg', 'Ace the Himalaya'),
            'ace_experts' => collect($experts)->map(fn ($e) => [
                'name' => $e[0], 'photo' => $this->media($e[1], $e[0]), 'phone_country' => $e[2], 'phone' => $e[3], 'whatsapp' => $e[4],
            ])->all(),
            'address' => 'A1 Business complex, Thamel Marg, Kathmandu, Bagmati Province 44600',
            'landlines' => ['+977 1 4523719', '+977 1 4523720'],
            'office_hours_week' => \App\Support\OfficeHours::defaults(),
            'office_hours' => '',
            'email' => 'sales@acethehimalaya.com',
            'sos_whatsapp' => '+977 985 1102225',
            'sos_mobile' => '+977 980 2002225',
            'recommended' => collect($recommended)->map(fn ($r) => ['name' => $r[0], 'logo' => $this->media($r[1], 'Recommended on '.$r[0]), 'url' => $r[2]])->all(),
            'facebook' => 'https://www.facebook.com/acethehimalaya',
            'facebook_group' => 'https://www.facebook.com/groups/everestguide',
            'instagram' => 'https://www.instagram.com/acethehimalaya/',
            'youtube' => 'https://www.youtube.com/@acethehimalayas',
            'tiktok' => 'https://www.tiktok.com/@acethehimalaya',
            'x_twitter' => 'https://twitter.com/acethehimalaya',
            'tripadvisor_review_count' => 3615,
            'tripadvisor_url' => $recommended[0][2],
            'google_review_count' => 771,
            'google_url' => 'https://g.page/r/Car__Z_bLuY8EBM/',
            'exped_url' => 'https://www.expedreview.com/guide/ace-the-himalaya',
            'tripadvisor_award_logo' => $this->media('tripadvisor-best-of-the-best-2026.png', 'Tripadvisor Travelers\' Choice, Best of the Best 2026'),
            'tripadvisor_award_show' => true,
            'co2_logo' => $this->media('co2-neutral-website.svg', 'Websites supporting climate projects'),
            'co2_url' => 'https://www.co2neutralwebsite.com/certificate/7729/en',
            'co2_show' => true,
        ];

        // the reusable notes, as on the current site (only written when none exist yet)
        Setting::firstOrCreate(['key' => 'site_notes'], ['value' => [
            ['id' => 'general', 'title' => 'Note', 'style' => 'warn', 'icon' => 'info', 'full' => false,
                'text' => '<p>Our standard itinerary might differ slightly due to flight cancellation or delay, weather, natural events, new government rules, or trekkers\' health. We look for your cooperation and flexibility. Adding two spare days after your trek is strongly advised, because flights to and from Lukla are often delayed or cancelled.</p>'],
            ['id' => 'lukla', 'title' => 'Lukla flight information', 'style' => 'info', 'icon' => 'plane', 'full' => false,
                'text' => '<p>During peak seasons (March, April, May, September, October and November) the flight to Lukla operates from Ramechhap/Manthali because of air traffic expansion, about a 5 to 6 hour drive from Kathmandu. During non-peak seasons (January, February, June, July, August and December) the flight operates from Kathmandu.</p><p>The decision on where flights operate depends on the airline and on the volume of travellers in the specific month. Bad weather, congested traffic at the airport and runway or topographical difficulties are the main reasons for delays and cancellations, so arranging one or two additional days is highly preferable.</p>'],
            ['id' => 'helicopter-option', 'title' => 'Helicopter Option', 'style' => 'info', 'icon' => 'heli', 'full' => true,
                'text' => '<p>You have the option to book a direct helicopter flight from Kathmandu to Lukla for an extra charge of USD 450 per person. This price is quoted on a 5-people sharing basis. This is the best alternative to avoid the long drive to Manthali airport during peak season (March, April, May, October, and November).</p>'],
            ['id' => 'pokhara-road-update', 'title' => 'Pokhara Road Update', 'style' => 'warn', 'icon' => 'info', 'full' => true,
                'text' => '<p>Please be advised that extensive road construction between Kathmandu and Pokhara has resulted in increased traffic congestion and air pollution. As a result, the journey, typically taking around 6-7 hours, may now require approximately 8-9 hours. We appreciate your patience and understanding during this time. Alternatively, there is the option to take a 30 min flight from Kathmandu to Pokhara and vice versa. The cost for a one-way flight is USD 140 per person.</p>'],
        ]]);

        foreach ($values as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }

        $this->different();
    }

    /** "What makes this trip different?": the blocks shown on every trip page, taken from the current website. Edits made in Site settings are kept. */
    public function different(): void
    {
        $d = json_decode(file_get_contents(database_path('seeders/different.json')), true);
        Setting::firstOrCreate(['key' => 'different_title'], ['value' => $d['title']]);
        Setting::firstOrCreate(['key' => 'different_items'], ['value' => collect($d['items'])->map(fn ($i) => [
            'icon' => $this->media($i['icon'], $i['title']), 'title' => $i['title'], 'text' => $i['text'],
        ])->all()]);
    }
}
