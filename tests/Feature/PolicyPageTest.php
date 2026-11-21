<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PolicyPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_sustainability_policy_comes_with_the_text_of_the_current_website_and_a_contents_list(): void
    {
        $d = $this->getJson('/api/pages/sustainability-policy')->assertOk()->assertJsonPath('data.template', 'policy')->json('data');

        $this->assertSame('Sustainability Policy', $d['title']);
        $this->assertSame(['Introduction', 'Our Core Values', 'Our Sustainability Achievements', 'Sustainability Management in the Company', 'Sustainability in Office Operation',
            'Independently Verified Recognition', 'Travelife Certified—Sustainability Statement', 'Sustainability and Public Relations', 'Sustainability Practices'], array_column($d['data']['toc'], 'title'));
        $this->assertSame('our-core-values', $d['data']['toc'][1]['id']);
        $this->assertStringContainsString('<h2 id="our-core-values">Our Core Values</h2>', $d['data']['html']);
        $this->assertStringContainsString('<h3>Human Rights and Labour Standards</h3>', $d['data']['html']);
        $this->assertStringContainsString('Ace-the-Himalaya-Sustainability-Report-2025.pdf', $d['data']['html']);   // links are kept
        $this->assertStringNotContainsString('page_id=', $d['data']['html']);
    }

    public function test_the_whole_text_is_one_field_and_the_contents_list_follows_what_is_pasted(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $page = Page::where('slug', 'sustainability-policy')->firstOrFail();

        Livewire::test(\App\Filament\Resources\Pages\Pages\EditPage::class, ['record' => $page->id])->assertSuccessful()->assertSee('Paste the whole text')->assertFormFieldExists('sections.body')
            ->fillForm(['sections.body' => '<h2>One</h2><p>First <a href="https://example.com">link</a>.</p><h2>Two</h2><h3>Part</h3><ul><li>Item</li></ul><h2>One</h2><p>Same title again.</p>'])
            ->call('save')->assertHasNoFormErrors();

        $d = $this->getJson('/api/pages/sustainability-policy')->assertOk()->json('data.data');
        $this->assertSame([['id' => 'one', 'title' => 'One'], ['id' => 'two', 'title' => 'Two'], ['id' => 'one-2', 'title' => 'One']], $d['toc']);   // a repeated title gets its own address
        $this->assertStringContainsString('href="https://example.com" target="_blank" rel="noopener">link</a>', $d['html']);   // an outside link opens in a new tab
    }
}
