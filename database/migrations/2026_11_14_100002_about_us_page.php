<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/** The /about-us/ page (template "About us"), filled with the company's own wording from the current website. */
return new class extends Migration
{
    public function up(): void
    {
        Page::firstOrCreate(['slug' => 'about-us'], [
            'title' => 'About us',
            'template' => 'about',
            'status' => 'published',
            'seo' => ['title' => 'About Ace the Himalaya | Locally owned trekking company in Nepal', 'description' => 'Ace the Himalaya is a locally owned, Travelife Certified adventure travel company in Kathmandu, running treks, tours and expeditions in Nepal, Bhutan and Tibet since 2006.'],
            'sections' => [
                'stats' => [
                    ['value' => '2006', 'label' => 'founded in Kathmandu'],
                    ['value' => '72', 'label' => 'guides, staff and representatives'],
                    ['value' => '3', 'label' => 'countries: Nepal, Bhutan and Tibet'],
                    ['value' => 'Top 1%', 'label' => 'Tripadvisor Travellers\' Choice Best of the Best'],
                ],
                'story_body' => '<p>Ace the Himalaya was founded in 2006 by Prem K. Khatry, who had worked for years as a freelance tour and trekking leader. His goal was simple: a fully Nepali-owned inbound operator in Kathmandu that looked after travellers and its own team equally well.</p><p>Today our head office is in Thamel, with representatives in the USA, Switzerland, Indonesia and South Korea. Many of our guides still started as porters with Prem on their first trek.</p>',
                'story_quote' => 'We want every traveller to leave as a friend of Nepal, and every guide to be proud of the work.',
                'story_quote_by' => 'Prem K. Khatry, founder',
                'apart' => [
                    ['title' => 'Locally owned, fully Nepali', 'text' => 'Our staff live in the regions they guide and work only for Ace. Office staff and crews in Kathmandu are on call for your whole trip, and we plan with local knowledge, not a catalogue.'],
                    ['title' => 'Responsible by design', 'text' => 'We are a Travelife Certified company. We cut single-use plastic, use Katadyn water filters on treks, choose environmentally responsible hotels and train every team member in Travelife standards.'],
                ],
                'vision_text' => 'To remain the leading and most trusted Himalayan travel company, setting the highest standards of safety, service and responsible tourism across Nepal, Bhutan and Tibet. Tourism should create work for local people while protecting the mountains and the cultures that make them special.',
                'mission_text' => 'To run responsible, high-quality adventure travel in the Himalayas with the highest standards of sustainability, safety and service. We design both expertly planned itineraries and fully customised trips, led by experienced local guides.',
                'values' => [
                    ['title' => 'Customer satisfaction', 'text' => 'Every plan starts with what you want from the trip.'],
                    ['title' => 'Preserving the Himalayas', 'text' => 'Less plastic, responsible partners and Travelife standards.'],
                    ['title' => 'Innovation and adaptability', 'text' => 'New routes, better gear and quick changes when conditions do.'],
                    ['title' => 'Community and collaboration', 'text' => 'Fair work for guides and porters and support for their villages.'],
                    ['title' => 'Trust and transparency', 'text' => 'Clear prices, honest advice and no hidden extras.'],
                ],
                'why' => [
                    ['title' => 'Local Himalayan experts', 'text' => 'Our staff live in the regions they guide and work only for Ace, with office staff and crews on call for your whole trip.'],
                    ['title' => 'Safety comes first', 'text' => 'First-aid trained guides, paced ascents for acclimatisation, daily contact with our Kathmandu office and helicopter evacuation when needed.'],
                    ['title' => 'Unbeatable value', 'text' => 'Direct partnerships with local providers mean better prices, flexible booking and generous cancellation and postponement terms.'],
                    ['title' => 'Top-notch service', 'text' => 'Skilled teams and service partners who also benefit their own communities.'],
                    ['title' => 'Ecotourism', 'text' => 'One of few Travelife Certified companies in Nepal. We cut plastic and support the Adventure Travel Conservation Fund.'],
                    ['title' => 'Socially responsible', 'text' => 'We support community projects with Sambhav Nepal, Rotary International and our voluntourism programmes.'],
                ],
                'responsible_text' => 'We believe tourism should be a force for positive, lasting change: work and income for local people, and respect for the places and cultures we visit.',
                'responsible_points' => [
                    ['text' => 'Travelife Certified, with every team member trained'],
                    ['text' => 'Katadyn water filtration on treks, to cut single-use plastic bottles'],
                    ['text' => 'Community projects with Sambhav Nepal and Rotary International'],
                    ['text' => 'Support for the Adventure Travel Conservation Fund'],
                    ['text' => 'Voluntourism programmes that support local schools'],
                ],
                'award_show' => true,
                'award_text' => 'Our Everest Base Camp Trek won Tripadvisor\'s Travellers\' Choice Best of the Best award in the Nature and Outdoor category. The award goes to fewer than 1% of more than 8 million listings.',
                'award_years' => [['year' => '2022'], ['year' => '2024'], ['year' => '2025'], ['year' => '2026']],
                'people_text' => 'Licensed, insured and first-aid trained, with more than 20 years of experience among our senior guides.',
                'leaders' => [
                    ['name' => 'Prem Khatry', 'role' => 'Founder, CEO & Managing Director', 'bio' => 'Prem started as a freelance trekking and tour leader before founding Ace the Himalaya in 2006. He still plans routes himself and knows most of our guides from their first season as porters.'],
                    ['name' => 'Sujan Khatry', 'role' => 'Executive Director & General Manager', 'bio' => 'Sujan Khatry is the Executive Director and General Manager of Ace the Himalaya, based in Kathmandu.'],
                ],
                'cta_show' => true,
            ],
        ]);
    }

    public function down(): void
    {
        Page::where('slug', 'about-us')->forceDelete();
    }
};
