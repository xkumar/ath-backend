<?php

namespace Tests\Feature;

use App\Filament\Pages\SiteSettings;
use App\Models\Setting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Site settings > Homepage: search engines: the title, description, share picture and noindex of the home page. */
class HomeSeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_home_page_has_no_seo_until_it_is_written(): void
    {
        $this->getJson('/api/home')->assertOk()
            ->assertJsonPath('data.seo.title', null)
            ->assertJsonPath('data.seo.description', null)
            ->assertJsonPath('data.seo.image', null)
            ->assertJsonPath('data.seo.noindex', false);
    }

    public function test_what_is_written_in_site_settings_goes_to_the_home_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');

        Livewire::test(SiteSettings::class)
            ->fillForm(['home_seo_title' => 'Trekking in Nepal | Ace the Himalaya', 'home_seo_description' => 'Guided treks since 2006.', 'home_seo_noindex' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Trekking in Nepal | Ace the Himalaya', Setting::where('key', 'home_seo_title')->value('value'));
        $this->getJson('/api/home')->assertOk()
            ->assertJsonPath('data.seo.title', 'Trekking in Nepal | Ace the Himalaya')
            ->assertJsonPath('data.seo.description', 'Guided treks since 2006.')
            ->assertJsonPath('data.seo.noindex', true);
    }

    public function test_the_title_and_description_have_a_length_limit(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        Livewire::test(SiteSettings::class)
            ->fillForm(['home_seo_title' => str_repeat('a', 71), 'home_seo_description' => str_repeat('b', 171)])
            ->call('save')
            ->assertHasFormErrors(['home_seo_title', 'home_seo_description']);
    }
}
