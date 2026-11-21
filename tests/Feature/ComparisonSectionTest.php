<?php

namespace Tests\Feature;

use App\Filament\Resources\HomepageSections\Pages\EditHomepageSection;
use App\Models\Destination;
use App\Models\HomepageSection;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The comparison section of the home page: one card per trip, each with its own list of items (text and an include toggle), no shared rows. */
class ComparisonSectionTest extends TestCase
{
    use RefreshDatabase;

    private function world(): array
    {
        HomepageSection::query()->delete();
        $d = Destination::create(['name' => 'Nepal', 'slug' => 'nepal']);
        $mk = fn ($slug) => Trip::create(['title' => strtoupper($slug), 'slug' => $slug, 'destination_id' => $d->id, 'duration_days' => 5, 'status' => 'published', 'wetravel_ref' => '1']);
        $s = HomepageSection::create(['type' => 'comparison', 'is_active' => true, 'sort' => 1, 'data' => ['heading' => 'Options', 'intro' => 'Pick one.', 'options' => []]]);

        return [$s, $mk('standard'), $mk('luxury')];
    }

    public function test_each_option_has_its_own_items_with_a_tick_or_a_minus(): void
    {
        [$s, $a, $b] = $this->world();
        $s->update(['data' => ['heading' => 'Options', 'intro' => 'Pick one.', 'options' => [
            ['trip_id' => $a->id, 'label' => 'Standard', 'items' => [['text' => '3-star hotel', 'included' => true], ['text' => 'Hot showers', 'included' => false], ['text' => '', 'included' => true]]],
            ['trip_id' => $b->id, 'label' => 'Luxury', 'items' => [['text' => '5-star hotel', 'included' => true]]],
        ]]]);

        $c = $this->getJson('/api/home')->assertOk()->json('data.comparison');
        $this->assertArrayNotHasKey('rows', $c);   // no shared comparison rows any more
        $this->assertSame([['text' => '3-star hotel', 'included' => true], ['text' => 'Hot showers', 'included' => false]], $c['options'][0]['items']);   // an item without text is dropped
        $this->assertSame([['text' => '5-star hotel', 'included' => true]], $c['options'][1]['items']);
        $this->assertArrayNotHasKey('values', $c['options'][0]);
    }

    public function test_the_items_are_edited_in_the_admin_and_the_old_rows_field_is_gone(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');
        [$s, $a] = $this->world();

        Livewire::test(EditHomepageSection::class, ['record' => $s->id])->assertSee('Options (one card each)')->assertDontSee('Comparison rows')
            ->fillForm(['data.options' => [['trip_id' => $a->id, 'label' => 'Standard', 'items' => [['text' => 'Meals', 'included' => true], ['text' => 'Helicopter', 'included' => false]]]]])
            ->call('save')->assertHasNoFormErrors();

        $items = $this->getJson('/api/home')->json('data.comparison.options.0.items');
        $this->assertSame(['Meals', 'Helicopter'], array_column($items, 'text'));
        $this->assertSame([true, false], array_column($items, 'included'));
    }
}
