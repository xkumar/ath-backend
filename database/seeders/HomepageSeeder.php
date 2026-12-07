<?php

namespace Database\Seeders;

use App\Models\HomepageSection;
use App\Models\Setting;
use Illuminate\Database\Seeder;

/** Default home page layout and site settings, taken from the approved home page mockup. */
class HomepageSeeder extends Seeder
{
    public function run(): void
    {
        $sections = [
            ['hero', [
                'title' => 'Premier Trekking Company in Nepal',
                'subtitle' => '**Experience the Difference** with local Himalayan experts since 2006.',
                'search_placeholder' => 'Search trips',
                'trust' => [
                    ['value' => '19 Years+', 'label' => 'Experience', 'icon' => 'summit'],
                    ['value' => '3600+', 'label' => 'TripAdvisor Reviews', 'icon' => 'review'],
                    ['value' => 'Best Price', 'label' => 'Guaranteed', 'icon' => 'tag'],
                    ['value' => 'Sustainability', 'label' => 'Committed to it', 'icon' => 'leaf'],
                ],
            ]],
            ['trip_tabs', ['heading' => 'Find your next adventure', 'tabs' => [
                ['label' => 'Best Sellers for 2026', 'icon' => 'star', 'trip_ids' => []],
                ['label' => 'Luxury & VIP Adventures', 'icon' => 'star', 'trip_ids' => []],
                ['label' => 'Peak Climbing', 'icon' => 'mountain', 'trip_ids' => []],
                ['label' => 'Short Treks', 'icon' => 'calendar', 'trip_ids' => []],
                ['label' => 'Bhutan Tours', 'icon' => 'map', 'trip_ids' => []],
            ]]],
            ['founder', ['heading' => 'Locally owned since 2006', 'facts' => [
                ['label' => 'Founded', 'value' => '2006'],
                ['label' => 'Head office', 'value' => 'Thamel, Kathmandu'],
            ], 'signature' => []]],
            ['credentials', ['items' => []]],
            ['testimonials', ['heading' => 'Loved by travellers worldwide', 'subheading' => 'Real reviews from the platforms travellers trust.', 'max_per_carousel' => 12]],
            ['why_ace', ['eyebrow' => 'Why Ace?', 'heading' => 'Why choose Ace the Himalaya', 'intro' => 'We have been helping you to explore the Himalayas since 2006. With local experts in Nepal, Bhutan & Tibet, we are dedicated to promoting eco-friendly and responsible tourism for your unforgettable Himalayan adventure.', 'link_label' => 'Find out more', 'link_url' => '/why-ace/', 'points' => [
                ['title' => 'Local Himalayan Experts', 'icon' => 'mountain', 'text' => 'Dedicated local professionals are primarily based in our travel destinations and work exclusively for Ace the Himalaya to give you an authentic Himalayan experience.'],
                ['title' => 'High Standard of Safety prioritized', 'icon' => 'shield', 'text' => 'Your safe and secure trip is our top priority. Fully health-trained guides and staff take care of you throughout the journey.'],
                ['title' => 'Unbeatable Value', 'icon' => 'tag', 'text' => 'We at Ace the Himalaya carefully curate our itineraries with the best possible services to guarantee that we provide you with the best trip that is value for money.'],
                ['title' => 'Top-Notch Service', 'icon' => 'users', 'text' => 'Well-experienced professional guides and staff are at your service to provide you with best quality trip experience.'],
                ['title' => 'Socially Responsible', 'icon' => 'heart', 'text' => 'Ace believes in giving back to society primarily through various charity works and encouraging local participation in social causes.'],
                ['title' => 'Guaranteed Departures', 'icon' => 'check', 'text' => 'Our trips have guaranteed departure dates. Once your booking is confirmed, your trip is guaranteed to run irrespective of the number of participants.'],
            ]]],
            ['video_reviews', ['heading' => 'They Aced It!', 'subheading' => 'Hear what our travelers have to say about their experience with Ace the Himalaya.', 'count' => 20]],
            ['destinations', ['heading' => 'Journey to the Himalayan Lands', 'intro' => 'Unveiling hidden wonders: Nepal, Bhutan and Tibet. Pick a destination to see every trek, tour and climb.']],
            ['activities', ['heading' => 'Explore by Activity', 'intro' => 'Treks, climbs, tours and festivals. Choose how you want to experience the Himalayas.', 'tiles' => []]],
            ['country_rails', ['rails' => [['heading' => 'Best of Bhutan', 'trip_ids' => []], ['heading' => 'Best of Tibet', 'trip_ids' => []]]]],
            ['faq', ['eyebrow' => 'FAQ', 'heading' => 'Frequently Asked Questions by Travelers', 'intro' => '', 'items' => []]],
            ['expert', ['heading' => 'Speak to an Expert', 'text' => 'Talk to a local trip planner on WhatsApp or book a call.']],
            ['community', require database_path('data/community_support.php')],
            ['blog', ['heading' => 'Blog from the Himalayas', 'link_label' => 'View all blogs', 'count' => 4]],
        ];
        foreach ($sections as $i => [$type, $data]) {
            HomepageSection::updateOrCreate(['type' => $type], ['data' => $data, 'sort' => $i, 'is_active' => true]);
        }

        $settings = [
            'whatsapp_number' => '+977 985 1233710', 'office_hours' => '', 'office_hours_week' => \App\Support\OfficeHours::defaults(),
            'address' => 'A1 Business complex, Thamel Marg, Kathmandu, Bagmati Province 44600',
            'tripadvisor_review_count' => 3615, 'years_experience' => 19,
            'locations' => [['name' => 'Nepal'], ['name' => 'Switzerland'], ['name' => 'USA'], ['name' => 'Indonesia'], ['name' => 'Korea']],
        ];
        foreach ($settings as $k => $v) {
            Setting::firstOrCreate(['key' => $k], ['value' => $v]);
        }
    }
}
