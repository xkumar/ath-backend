<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\Trip;
use App\Support\IconRegistry;
use App\Support\PackingIcons;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PackingIconsTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_packing_icon_is_in_the_icons_screen_including_the_general_equipment_picture(): void
    {
        $names = array_keys(IconRegistry::set('pack'));
        foreach (['documents', 'feet', 'first-aid', 'hand-gloves', 'lower-body', 'others', 'torso', 'undergarments', 'upper-body', 'equipment-general', 'climbing', 'mountain-biking', 'motorcycling'] as $n) {
            $this->assertContains($n, $names);
        }
        $this->assertTrue(IconRegistry::isPicture(IconRegistry::all()['pack-equipment-general']));
        $this->assertFalse(IconRegistry::isPicture(IconRegistry::all()['pack-feet']));
        // the picture is not sent with every page, it is loaded as a file
        $list = collect($this->getJson('/api/icons')->json('data'));
        $this->assertStringNotContainsString('equipment-general', $list->toJson());
        $this->get('/api/icons/pack-equipment-general.svg')->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
    }

    public function test_a_category_uses_the_icon_chosen_in_the_settings_else_one_matched_from_its_name_else_others(): void
    {
        Setting::updateOrCreate(['key' => 'packing_categories'], ['value' => [
            ['name' => 'Feet', 'icon' => 'pack-torso'],            // chosen: wins over the name
            ['name' => 'Hands', 'icon' => null],                   // none chosen: matched from the name
            ['name' => 'Snacks', 'icon' => null],                  // no match: others
            ['name' => 'Gone', 'icon' => 'pack-does-not-exist'],   // an icon that was deleted: falls back
        ]]);

        $this->assertSame('pack-torso', PackingIcons::for('Feet'));
        $this->assertSame('pack-hand-gloves', PackingIcons::for('Hands'));
        $this->assertSame('pack-others', PackingIcons::for('Snacks'));
        $this->assertSame('pack-others', PackingIcons::for('Gone'));
        $this->assertSame('pack-climbing', PackingIcons::for('Climbing equipment'));
        $this->assertSame('pack-mountain-biking', PackingIcons::for('Mountain biking'));
        $this->assertSame('pack-motorcycling', PackingIcons::for('Motorcycling gear'));
        $this->assertSame('pack-feet', PackingIcons::for('Not in the list: feet'));   // a category that is not listed is matched from its name
    }

    public function test_the_trip_api_sends_the_icon_of_each_packing_category(): void
    {
        Setting::updateOrCreate(['key' => 'packing_categories'], ['value' => [['name' => 'Feet', 'icon' => 'pack-torso'], ['name' => 'General', 'icon' => 'pack-equipment-general']]]);
        $dest = \App\Models\Destination::firstOrCreate(['slug' => 'nepal'], ['name' => 'Nepal', 'deposit_percent' => 20]);
        $trip = Trip::create(['title' => 'T', 'slug' => 't', 'destination_id' => $dest->id, 'duration_days' => 5, 'status' => 'published', 'wetravel_ref' => '1']);
        $trip->packingItems()->create(['category' => 'Feet', 'text' => 'Boots', 'sort' => 0]);
        $trip->packingItems()->create(['category' => 'General', 'text' => 'Duffel', 'sort' => 1]);

        $g = $this->getJson('/api/trips/t')->json('data.packing.groups');
        $this->assertSame([['Feet', 'pack-torso', false], ['General', 'pack-equipment-general', true]], array_map(fn ($x) => [$x['name'], $x['icon'], $x['icon_picture']], $g));
    }

    public function test_the_site_settings_screen_edits_the_name_and_icon_of_each_packing_category(): void
    {
        $this->actingAs(\App\Models\User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');
        Setting::updateOrCreate(['key' => 'packing_categories'], ['value' => [['name' => 'Feet', 'icon' => 'pack-feet']]]);

        $t = \Livewire\Livewire::test(\App\Filament\Pages\SiteSettings::class)->assertSuccessful()->assertSee('Packing categories');
        $rows = array_values($t->get('data.packing_categories'));
        $this->assertSame([['Feet', 'pack-feet']], array_map(fn ($r) => [$r['name'], $r['icon']], $rows));

        $t->fillForm(['packing_categories' => [['name' => 'Feet', 'icon' => 'pack-torso'], ['name' => 'Snacks', 'icon' => 'pack-others']]])->call('save')->assertHasNoFormErrors();
        $this->assertEquals([['name' => 'Feet', 'icon' => 'pack-torso'], ['name' => 'Snacks', 'icon' => 'pack-others']], array_values(Setting::where('key', 'packing_categories')->first()->value));
    }
}
