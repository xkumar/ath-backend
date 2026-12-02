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

    public function test_a_long_title_and_description_only_give_a_warning_and_are_saved(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $title = str_repeat('a', 90);
        $description = str_repeat('b', 300);

        Livewire::test(SiteSettings::class)
            ->fillForm(['home_seo_title' => $title, 'home_seo_description' => $description])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($title, Setting::where('key', 'home_seo_title')->value('value'));
        $this->assertSame($description, Setting::where('key', 'home_seo_description')->value('value'));
    }

    public function test_a_trip_page_and_post_save_with_a_seo_text_longer_than_recommended(): void
    {
        $this->seed([\Database\Seeders\ReferenceDataSeeder::class, \Database\Seeders\TestDataSeeder::class]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $trip = \App\Models\Trip::where('slug', 'langtang-valley-trek')->first();

        Livewire::test(\App\Filament\Resources\Trips\Pages\EditTrip::class, ['record' => $trip->id])
            ->fillForm(['seo.title' => str_repeat('t', 100), 'seo.description' => str_repeat('d', 400)])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(100, mb_strlen($trip->fresh()->seo['title']));
        $this->assertSame(400, mb_strlen($trip->fresh()->seo['description']));
    }

    public function test_the_counter_warns_only_above_the_recommended_length(): void
    {
        $field = \App\Filament\Support\Seo::title();
        $this->assertSame(60, \App\Filament\Support\Seo::TITLE);
        $this->assertSame(160, \App\Filament\Support\Seo::DESCRIPTION);
        $this->assertInstanceOf(\Filament\Forms\Components\TextInput::class, $field);
        $this->assertNull($field->getMaxLength());   // never invalid because of the length
        $this->assertNull(\App\Filament\Support\Seo::description()->getMaxLength());
    }
}
