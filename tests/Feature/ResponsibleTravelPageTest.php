<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use Datlechin\FilamentMenuBuilder\Models\MenuItem;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ResponsibleTravelPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_comes_with_the_text_and_nine_cards_of_the_current_website(): void
    {
        $d = $this->getJson('/api/pages/responsible-travel')->assertOk()->assertJsonPath('data.template', 'responsible-travel')->json('data');
        $x = $d['data'];

        $this->assertSame('Responsible Travel', $d['content']['heading']);
        $this->assertStringContainsString('We are well aware of our Corporate Social Initiative', $d['content']['lead']);
        $this->assertCount(2, $x['paragraphs']);   // the two paragraphs after the introduction
        $this->assertStringStartsWith('We believe that businesses', $x['paragraphs'][0]);
        $this->assertCount(9, $x['cards']);
        $this->assertSame('Covid-19 Emergency Response', $x['cards'][0]['title']);
        $this->assertSame('Covid-19 Emergency Response', $x['cards'][0]['image']['alt']);
        $this->assertSame('Voluntourism Trips in Nepal', $x['cards'][8]['title']);
        $this->assertNull($x['banner']);
    }

    public function test_the_menu_says_responsible_travel_and_no_longer_csi(): void
    {
        $this->seed(\Database\Seeders\MenuSeeder::class);   // a new site gets its menus from the seeder (an existing one was changed by the page's migration)
        $this->assertSame(0, MenuItem::where('title', 'CSI')->count());
        $this->assertSame(0, MenuItem::where('url', '/csi/')->count());
        $this->assertSame(1, MenuItem::where('url', '/responsible-travel/')->where('title', 'Responsible Travel')->count());
        $this->assertStringContainsString('"url":"\/responsible-travel\/"', $this->get('/api/menus')->assertOk()->getContent());
    }

    public function test_the_page_can_be_edited_in_the_admin(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $page = Page::where('slug', 'responsible-travel')->firstOrFail();

        Livewire::test(\App\Filament\Resources\Pages\Pages\EditPage::class, ['record' => $page->id])->assertSuccessful()
            ->assertSee('Cards')->assertSee('Cover picture (optional)')
            ->fillForm(['sections.heading' => 'Travel responsibly'])->call('save')->assertHasNoFormErrors();

        $d = $this->getJson('/api/pages/responsible-travel')->assertOk()->json('data');
        $this->assertSame('Travel responsibly', $d['content']['heading']);
        $this->assertCount(9, $d['data']['cards']);   // saving keeps the cards
    }

    public function test_a_card_can_be_a_link_to_this_site_or_another_site_and_anything_else_is_ignored(): void
    {
        $page = Page::where('slug', 'responsible-travel')->firstOrFail();
        $cards = $page->sections['cards'];
        $cards[0]['link_url'] = 'https://example.com/report';
        $cards[1]['link_url'] = '/contact-us/';
        $cards[2]['link_url'] = 'javascript:alert(1)';
        $cards[3]['link_url'] = '   ';
        $page->update(['sections' => array_merge($page->sections, ['cards' => $cards])]);

        $c = $this->getJson('/api/pages/responsible-travel')->assertOk()->json('data.data.cards');
        $this->assertSame(['https://example.com/report', '/contact-us/', null, null], [$c[0]['url'], $c[1]['url'], $c[2]['url'], $c[3]['url']]);
        $this->assertSame('/sustainability-policy/', $c[5]['url']);   // the policy card of the new page links to the sustainability policy
        $this->assertNull($c[4]['url']);
    }
}
