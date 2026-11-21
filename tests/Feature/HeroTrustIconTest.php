<?php

namespace Tests\Feature;

use App\Models\HomepageSection;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The trust bar of the home page hero takes its icons from the Icons section. */
class HeroTrustIconTest extends TestCase
{
    use RefreshDatabase;

    private function hero(array $trust): HomepageSection
    {
        HomepageSection::query()->delete();

        return HomepageSection::create(['type' => 'hero', 'sort' => 1, 'is_active' => true, 'data' => ['title' => 'Hero', 'trust' => $trust]]);
    }

    private function trustOnHome(): array
    {
        return $this->getJson('/api/home')->assertOk()->json('data.hero.trust');
    }

    public function test_any_icon_of_the_icons_section_can_be_picked_and_reaches_the_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $s = $this->hero([['value' => '19 Years+', 'label' => 'Experience', 'icon' => 'hero-summit']]);
        $this->assertArrayHasKey('day-altitude', \App\Support\IconRegistry::all());

        $page = Livewire::test(\App\Filament\Resources\HomepageSections\Pages\EditHomepageSection::class, ['record' => $s->id]);
        $options = collect($page->instance()->form->getFlatComponents())->first(fn ($c) => $c instanceof \Filament\Forms\Components\Select && $c->getName() === 'icon');
        $this->assertNotNull($options);
        $groups = $options->getOptions();
        $this->assertTrue(collect($groups)->flatMap(fn ($g) => array_keys((array) $g))->contains('day-altitude'));   // icons of every set are on offer, not only the hero ones

        $data = $s->fresh()->data;
        $data['trust'][0]['icon'] = 'day-altitude';
        $page->fillForm(['data' => $data])->call('save')->assertHasNoFormErrors();

        $this->assertSame('day-altitude', $this->trustOnHome()[0]['icon']);
    }

    public function test_the_short_names_saved_before_the_picker_and_an_empty_choice_still_work(): void
    {
        $this->hero([
            ['value' => 'a', 'label' => 'A', 'icon' => 'summit'],
            ['value' => 'b', 'label' => 'B', 'icon' => 'hero-leaf'],
            ['value' => 'c', 'label' => 'C', 'icon' => null],
        ]);

        $t = $this->trustOnHome();
        $this->assertSame('hero-summit', $t[0]['icon']);   // an old short name is the icon of the hero set
        $this->assertSame('hero-leaf', $t[1]['icon']);
        $this->assertNull($t[2]['icon']);                  // no icon chosen: no icon is drawn
    }

    public function test_there_is_no_separate_trust_stats_section_any_more(): void
    {
        $this->seed(\Database\Seeders\HomepageSeeder::class);
        $this->assertFalse(HomepageSection::where('type', 'trust_stats')->exists());   // the trust bar lives in the hero

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        Livewire::test(\App\Filament\Resources\HomepageSections\Pages\ListHomepageSections::class)->assertSuccessful();
        $select = collect(Livewire::test(\App\Filament\Resources\HomepageSections\Pages\CreateHomepageSection::class)->instance()->form->getFlatComponents())
            ->first(fn ($c) => $c instanceof \Filament\Forms\Components\Select && $c->getName() === 'type');
        $this->assertArrayNotHasKey('trust_stats', $select->getOptions());
        $this->assertArrayHasKey('hero', $select->getOptions());
    }
}
