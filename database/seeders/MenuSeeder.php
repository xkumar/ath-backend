<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\Destination;
use App\Models\Trip;
use Datlechin\FilamentMenuBuilder\Models\Menu;
use Datlechin\FilamentMenuBuilder\Models\MenuItem;
use Datlechin\FilamentMenuBuilder\Models\MenuLocation;
use Illuminate\Database\Seeder;

/** Starting menus, taken from the approved mockup. Editors change them in Website > Menus. */
class MenuSeeder extends Seeder
{
    private const PATHS = [
        'About Us' => '/about-us/', 'Meet Our Team' => '/meet-our-team/', 'Meet Our Founder' => '/team/prem-k-khatry/', 'Why Ace?' => '/why-ace/',
        'Our Fleets' => '/our-fleets/', 'Book with Confidence' => '/book-with-confidence/', 'Awards and Achievements' => '/awards/',
        'Our Affiliations' => '/affiliations/', 'Legal Documents' => '/legal-documents/', 'Responsible Travel' => '/responsible-travel/', 'Sustainability Policy' => '/sustainability-policy/',
        'Customer Reviews' => '/reviews/', 'Video Reviews' => '/video-reviews/', 'Blog' => '/blog/', 'Request a Brochure' => '/request-a-brochure/',
        'Sign Up for Newsletter' => '/newsletter/', 'Terms and Conditions' => '/terms-and-conditions/', 'Contact Us' => '/contact-us/',
        'Partner with ACE' => '/partner-with-ace/', '17 Reasons to Choose Ace' => '/why-ace/', 'Privacy Policy' => '/privacy-policy/',
        'Cookie Policy' => '/cookie-policy/', 'Site Map' => '/site-map/', 'Mission Statement' => '/mission-statement/',
    ];

    public function run(): void
    {
        $this->header();

        $this->menu('Footer: Destinations', 'footer-destinations', array_map(
            fn (string $slug) => ['model' => Destination::where('slug', $slug)->first()],
            ['nepal', 'bhutan', 'tibet', 'multi-country'],
        ));
        $this->menu('Footer: Main Activities', 'footer-activities', array_map(
            fn (string $slug) => ['model' => Activity::where('slug', $slug)->first()],
            ['trekking-in-nepal', 'luxury-treks-in-nepal', 'climbing-and-expedition-in-nepal', 'mountain-biking-in-nepal'],
        ));
        $this->menu('Footer: Company', 'footer-company', array_map(fn ($t) => ['link' => $t],
            ['About Us', 'Meet Our Team', '17 Reasons to Choose Ace', 'Awards and Achievements', 'Contact Us', 'Mission Statement']));
        $this->menu('Footer: Useful Links', 'footer-useful', array_map(fn ($t) => ['link' => $t],
            ['Blog', 'Terms and Conditions', 'Sustainability Policy', 'Privacy Policy', 'Cookie Policy', 'Site Map']));
    }

    /** Main header menu: countries and regions with activity tabs and trips, plus About Us with its columns. */
    private function header(): void
    {
        // The first version of this seeder created a separate "About Us" menu; the header menu replaces it.
        if ($old = Menu::where('name', 'About Us')->first()) {
            $old->delete();
        }

        $menu = Menu::firstOrCreate(['name' => 'Header'], ['is_visible' => true]);
        if (! $menu->items()->exists()) {
            $nav = json_decode(file_get_contents(database_path('seeders/header_menu.json')), true);
            foreach ($nav as $i => $country) {
                $top = $this->item($menu, null, $country['title'], $country['url'], $i, $country['url'] ? 'link' : 'text');
                foreach ($country['tabs'] as $j => $tab) {
                    $tabItem = $this->item($menu, $top->id, $tab['title'], $tab['url'], $j);
                    foreach ($tab['trips'] as $k => [$title, $days, $url]) {
                        $slug = str_starts_with($url, '/trip/') ? trim(substr($url, 6), '/') : null;
                        $trip = $slug ? Trip::where('slug', $slug)->first() : null;
                        $trip
                            ? MenuItem::create(['menu_id' => $menu->id, 'parent_id' => $tabItem->id, 'type' => 'model', 'title' => $trip->title, 'linkable_type' => Trip::class, 'linkable_id' => $trip->id, 'order' => $k])
                            : $this->item($menu, $tabItem->id, $title, $url, $k, 'link', $days ? ['days' => $days] : null);
                    }
                }
            }
            $about = $this->item($menu, null, 'About Us', '/about-us/', count($nav));
            foreach ([
                ['About', ['About Us', 'Meet Our Team', 'Meet Our Founder', 'Why Ace?', 'Our Fleets']],
                ['Trust', ['Book with Confidence', 'Awards and Achievements', 'Our Affiliations', 'Legal Documents', 'Responsible Travel', 'Sustainability Policy', 'Customer Reviews', 'Video Reviews']],
                ['Resources', ['Blog', 'Request a Brochure', 'Sign Up for Newsletter', 'Terms and Conditions']],
                ['Contact', ['Contact Us', 'Partner with ACE']],
            ] as $c => [$heading, $links]) {
                $col = MenuItem::create(['menu_id' => $menu->id, 'parent_id' => $about->id, 'type' => 'text', 'title' => $heading, 'order' => $c]);
                foreach ($links as $l => $title) {
                    $this->link($menu, $col->id, $title, $l);
                }
            }
        }
        MenuLocation::where('location', 'about-us')->delete();
        MenuLocation::firstOrCreate(['location' => 'header'], ['menu_id' => $menu->id]);
    }

    private function item(Menu $menu, ?int $parent, string $title, ?string $url, int $order, string $type = 'link', ?array $data = null): MenuItem
    {
        $type = $url ? 'link' : 'text';

        return MenuItem::create(['menu_id' => $menu->id, 'parent_id' => $parent, 'type' => $type, 'title' => $title, 'url' => $url, 'order' => $order, 'data' => $data]);
    }

    /** @param list<array<string,mixed>> $items headings with children, or flat links / model links */
    private function menu(string $name, string $location, array $items): void
    {
        $menu = Menu::firstOrCreate(['name' => $name], ['is_visible' => true]);
        if ($menu->items()->exists()) {
            return;   // never overwrite menus an editor has changed
        }
        foreach ($items as $i => $item) {
            if (isset($item[1]) && is_array($item[1])) {
                $heading = MenuItem::create(['menu_id' => $menu->id, 'type' => 'text', 'title' => $item[0], 'order' => $i]);
                foreach ($item[1] as $j => $title) {
                    $this->link($menu, $heading->id, $title, $j);
                }
            } elseif (isset($item['model']) && $item['model']) {
                $m = $item['model'];
                MenuItem::create(['menu_id' => $menu->id, 'type' => 'model', 'title' => $m->getMenuTitle(), 'linkable_type' => $m::class, 'linkable_id' => $m->getKey(), 'order' => $i]);
            } elseif (isset($item['link'])) {
                $this->link($menu, null, $item['link'], $i);
            }
        }
        MenuLocation::firstOrCreate(['location' => $location], ['menu_id' => $menu->id]);
    }

    private function link(Menu $menu, ?int $parent, string $title, int $order): void
    {
        MenuItem::create(['menu_id' => $menu->id, 'parent_id' => $parent, 'type' => 'link', 'title' => $title, 'url' => self::PATHS[$title] ?? '/', 'order' => $order]);
    }
}
