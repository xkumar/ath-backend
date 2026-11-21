<?php

namespace Tests\Feature;

use App\Filament\Resources\HomepageSections\Pages\EditHomepageSection;
use App\Models\Destination;
use App\Models\HomepageSection;
use App\Models\User;
use Awcodes\Curator\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The destination tiles of the home page: chosen in the admin (destination and picture), or every destination with a hero image. */
class HomeDestinationTilesTest extends TestCase
{
    use RefreshDatabase;

    private function media(string $name): Media
    {
        return Media::create(['disk' => 'public', 'directory' => 'tests', 'visibility' => 'public', 'name' => $name, 'path' => "tests/$name.jpg", 'ext' => 'jpg', 'type' => 'image/jpeg', 'size' => 1, 'width' => 960, 'height' => 640, 'alt' => $name]);
    }

    private function world(): array
    {
        HomepageSection::query()->delete();
        $nepal = Destination::create(['name' => 'Nepal', 'slug' => 'nepal', 'hero_media_id' => $this->media('nepal')->id, 'sort' => 1]);
        $bhutan = Destination::create(['name' => 'Bhutan', 'slug' => 'bhutan', 'hero_media_id' => $this->media('bhutan')->id, 'sort' => 2]);
        $multi = Destination::create(['name' => 'Multi Country', 'slug' => 'multi-country', 'sort' => 3]);   // no hero image
        $section = HomepageSection::create(['type' => 'destinations', 'is_active' => true, 'sort' => 1, 'data' => ['heading' => 'Journey', 'tiles' => []]]);

        return [$section, $nepal, $bhutan, $multi];
    }

    private function tiles(): array
    {
        return $this->getJson('/api/home')->json('data.destinations.tiles');
    }

    public function test_with_no_tiles_chosen_every_destination_with_a_hero_image_is_shown(): void
    {
        $this->world();

        $this->assertSame(['Nepal', 'Bhutan'], array_column($this->tiles(), 'name'));
    }

    public function test_chosen_tiles_come_in_order_with_their_own_picture_or_the_destinations(): void
    {
        [$section, $nepal, $bhutan, $multi] = $this->world();
        $pic = $this->media('special');
        $section->update(['data' => ['tiles' => [
            ['destination_id' => $bhutan->id, 'image' => null],        // the destination's picture
            ['destination_id' => $nepal->id, 'image' => $pic->id],     // its own picture
            ['destination_id' => $multi->id, 'image' => null],         // no picture anywhere: no tile
        ]]]);

        $t = $this->tiles();
        $this->assertSame(['Bhutan', 'Nepal'], array_column($t, 'name'));   // the destination's own name
        $this->assertSame('/bhutan/', $t[0]['url']);
        $this->assertStringContainsString('bhutan.jpg', $t[0]['image']['url']);
        $this->assertStringContainsString('special.jpg', $t[1]['image']['url']);
    }

    public function test_the_tiles_are_edited_in_the_admin(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');
        [$section, $nepal, $bhutan] = $this->world();

        Livewire::test(EditHomepageSection::class, ['record' => $section->id])->assertSee('Destination tiles')
            ->assertFormFieldDoesNotExist('label')->fillForm(['data.tiles' => [['destination_id' => $bhutan->id], ['destination_id' => $nepal->id]]])
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame(['Bhutan', 'Nepal'], array_column($this->tiles(), 'name'));   // the order set in the admin
    }
}
