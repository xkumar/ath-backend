<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Datlechin\FilamentMenuBuilder\Models\Menu;
use Datlechin\FilamentMenuBuilder\Models\MenuItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_menus_api_returns_nested_trees_per_location(): void
    {
        $data = $this->getJson('/api/menus')->assertOk()->json('data');

        $header = $data['header'];
        $this->assertSame(['Nepal', 'Bhutan', 'Tibet', 'Nepal Treks', 'About Us'], array_column($header, 'title'));
        $this->assertSame('Trekking in Nepal', $header[0]['children'][0]['title']);          // tab
        $this->assertSame('/trekking-in-nepal/', $header[0]['children'][0]['url']);
        $this->assertNotEmpty($header[0]['children'][0]['children'][0]['days']);            // trip with its duration
        $this->assertSame('About', $header[4]['children'][0]['title']);                      // column heading
        $this->assertSame('text', $header[4]['children'][0]['type']);
        $this->assertSame('/about-us/', $header[4]['children'][0]['children'][0]['url']);
        $this->assertSame('/nepal/', $data['footer-destinations'][0]['url']);   // model link: URL follows the destination slug
    }

    public function test_custom_links_can_be_added_anywhere_in_the_header(): void
    {
        $menu = Menu::location('header');
        MenuItem::create(['menu_id' => $menu->id, 'type' => 'link', 'title' => 'Offers', 'url' => '/offers/', 'order' => 9]);                // top level
        $tab = $menu->items()->whereNull('parent_id')->orderBy('order')->first()->children()->first();
        MenuItem::create(['menu_id' => $menu->id, 'parent_id' => $tab->id, 'type' => 'link', 'title' => 'Custom trip', 'url' => '/trip/custom/', 'data' => ['days' => '5 Days'], 'order' => 0]);

        $header = $this->getJson('/api/menus')->json('data.header');
        $this->assertSame('Offers', collect($header)->last()['title']);
        $custom = collect($header[0]['children'][0]['children'])->firstWhere('title', 'Custom trip');
        $this->assertSame('5 Days', $custom['days']);
        $this->assertSame('/trip/custom/', $custom['url']);
    }

    public function test_changes_to_a_menu_show_up_in_the_api(): void
    {
        $menu = Menu::location('footer-useful');
        $first = $menu->items()->orderBy('order')->first();
        $first->update(['title' => 'Our Blog', 'order' => 99]);                 // rename + move to the end
        MenuItem::create(['menu_id' => $menu->id, 'parent_id' => $first->id, 'type' => 'link', 'title' => 'Child', 'url' => '/child/']); // nest

        $titles = collect($this->getJson('/api/menus')->json('data.footer-useful'))->pluck('title');
        $this->assertSame('Our Blog', $titles->last());
        $this->assertSame('Child', $this->getJson('/api/menus')->json('data.footer-useful.5.children.0.title'));
    }

    public function test_renaming_a_destination_updates_its_menu_link(): void
    {
        Destination::where('slug', 'tibet')->first()->update(['slug' => 'tibet-tours']);

        $urls = collect($this->getJson('/api/menus')->json('data.footer-destinations'))->pluck('url');
        $this->assertContains('/tibet-tours/', $urls->all());
    }

    public function test_menu_screens_open_for_an_admin(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get('/admin/menus')->assertOk();
        $this->get('/admin/menus/'.Menu::first()->id.'/edit')->assertOk();
    }

    public function test_every_menu_item_shows_a_visible_delete_icon(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');
        $html = \Livewire\Livewire::test(\Datlechin\FilamentMenuBuilder\Resources\MenuResource\Pages\EditMenu::class, ['record' => Menu::first()->id])->html();

        preg_match_all('#<button[^>]*aria-label="Delete"[^>]*>.*?</button>#s', $html, $m);
        $this->assertNotEmpty($m[0]);
        foreach ($m[0] as $button) {
            // the trash drawing plus the small spinner: a button with only the spinner looks empty
            $this->assertGreaterThanOrEqual(2, substr_count($button, '<svg'), 'a delete button has no icon');
        }
    }
}
