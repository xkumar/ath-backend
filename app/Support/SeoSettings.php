<?php

namespace App\Support;

/**
 * Site settings > Search engines: what search engines are told about the business (the TravelAgency of every page) and which
 * structured-data blocks are switched on. Phone, e-mail, address, opening hours, social links and logo are NOT here: they come
 * from the Head office, Social and Logo settings so nothing is typed twice.
 */
class SeoSettings
{
    public const DEFAULTS = [
        'seo_legal_name' => 'Ace the Himalaya',
        'seo_registered_name' => '',
        'seo_description' => 'Locally owned, Travelife Certified trekking and adventure travel company in Kathmandu, Nepal, running treks, peak climbing and tours in Nepal, Bhutan and Tibet since 2006.',
        'seo_founding_year' => '2006',
        'seo_founder' => 'Prem K. Khatry',
        'seo_price_range' => '$$',
        'seo_latitude' => '27.7152',
        'seo_longitude' => '85.3123',
        'seo_address_locality' => 'Kathmandu',
        'seo_address_region' => 'Bagmati Province',
        'seo_postal_code' => '44600',
        'seo_country_code' => 'NP',
        'seo_map_link' => '',
        'seo_area_served' => ['Nepal', 'Bhutan', 'Tibet'],
        'seo_awards' => ['Tripadvisor Travellers\' Choice Best of the Best 2022', 'Tripadvisor Travellers\' Choice Best of the Best 2024', 'Tripadvisor Travellers\' Choice Best of the Best 2025', 'Tripadvisor Travellers\' Choice Best of the Best 2026'],
        'seo_agency_on' => true,
        'seo_website_on' => true,
        'seo_breadcrumbs_on' => true,
        'seo_trip_on' => true,
        'seo_blog_on' => true,
        'seo_faq_on' => true,
    ];

    /** Every key with its saved value, or the default when it was never saved. */
    public static function values(array $settings): array
    {
        $out = [];
        foreach (self::DEFAULTS as $k => $d) {
            $v = $settings[$k] ?? null;
            if (is_bool($d)) {
                $out[$k] = $v === null ? $d : (bool) $v;
            } else {
                $out[$k] = ($v === null || $v === '' || $v === []) ? $d : $v;
            }
        }

        return $out;
    }

    /** What the website needs. @param array<string, mixed> $settings the `settings` table as key => value */
    public static function forApi(array $settings): array
    {
        $v = self::values($settings);
        $list = fn ($x) => collect((array) $x)->map(fn ($i) => is_array($i) ? ($i['value'] ?? reset($i)) : $i)->filter()->values()->all();

        return [
            'legal_name' => $v['seo_legal_name'],
            'map_link' => $v['seo_map_link'],
            'registered_name' => $v['seo_registered_name'],
            'description' => $v['seo_description'],
            'founding_year' => $v['seo_founding_year'],
            'founder' => $v['seo_founder'],
            'price_range' => $v['seo_price_range'],
            'geo' => is_numeric($v['seo_latitude']) && is_numeric($v['seo_longitude']) ? ['lat' => (float) $v['seo_latitude'], 'lng' => (float) $v['seo_longitude']] : null,
            'address' => ['locality' => $v['seo_address_locality'], 'region' => $v['seo_address_region'], 'postal_code' => $v['seo_postal_code'], 'country' => $v['seo_country_code']],
            'area_served' => $list($v['seo_area_served']),
            'awards' => $list($v['seo_awards']),
            'on' => [
                'agency' => $v['seo_agency_on'], 'website' => $v['seo_website_on'], 'breadcrumbs' => $v['seo_breadcrumbs_on'],
                'trip' => $v['seo_trip_on'], 'blog' => $v['seo_blog_on'], 'faq' => $v['seo_faq_on'],
            ],
        ];
    }
}
