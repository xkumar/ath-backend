<?php

use Awcodes\Curator\Models\Media;

/**
 * The home page section "Community support": the text of "Our CSI with Sambhav Nepal" on the trip pages, with a grid of photos and an icon for each of the major works.
 * The photos are looked up in the media library by file name; one that is not there is left out (pick it in Website > Homepage Sections).
 */
$photo = fn (string $file) => ($id = Media::where('path', 'like', '%/'.$file)->value('id')) ? ['image' => (int) $id] : null;

return [
    'eyebrow' => 'Community support',
    'heading' => 'Giving back through Sambhav Nepal',
    'intro_html' => '<p>Ace the Himalaya supports the communities that make tourism in Nepal possible. Since 2007, we have partnered with <a href="https://www.sambhavnepal.org/">Sambhav Nepal</a>, a local NGO founded by our MD &amp; CEO Prem Khatry, supporting education, health, women’s empowerment, disaster relief, and <a href="/nepal/voluntourism-nepal/">community volunteer programs</a>.</p>',
    'button_label' => 'Visit Sambhav Nepal',
    'button_url' => 'https://www.sambhavnepal.org/',
    'button2_label' => 'Community volunteer programs',
    'button2_url' => '/nepal/voluntourism-nepal/',
    'photos' => array_values(array_filter([$photo('earthquake.webp'), $photo('sambhav-1.webp'), $photo('voluntourism.webp'), $photo('ambulance-distribution.jpg')])),
    'items' => [
        ['icon' => 'community-students', 'text' => '<p>Supported <strong>25,000+ students</strong> in Gorkha District community schools with winter clothing, school bags, and other supplies.</p>'],
        ['icon' => 'community-health-lab', 'text' => '<p>Established and supported <strong>10 health laboratories</strong>, benefiting <strong>230,000+ people</strong>.</p>'],
        ['icon' => 'community-women', 'text' => '<p>Empowered <strong>8,000+ women</strong> through cultural promotion and livelihood development projects.</p>'],
        ['icon' => 'community-ambulance', 'text' => '<p>Provided <strong>13 ambulances</strong> and served as a frontline responder during the 2015 earthquake, COVID-19, floods, landslides, and other disasters.</p>'],
        ['icon' => 'community-graduate', 'text' => '<p>Supported <strong>34+ students</strong> in pursuing PCL-level higher education.</p>'],
        ['icon' => 'community-house', 'text' => '<p>Built or supported <strong>75+ houses</strong> for earthquake-affected households, and rebuilt school buildings and hostels benefiting <strong>4,500+ students</strong>.</p>'],
    ],
];
