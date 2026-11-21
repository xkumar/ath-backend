<?php

namespace Tests\Feature;

use App\Filament\Resources\Activities\Pages\ListActivities;
use App\Filament\Resources\Pages\Pages\ListPages;
use App\Filament\Resources\Posts\Pages\ListPosts;
use App\Filament\Resources\Trips\Pages\EditTrip;
use App\Filament\Resources\Trips\Pages\ListTrips;
use App\Models\Destination;
use App\Models\Page;
use App\Models\Post;
use App\Models\Trip;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DuplicateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');
    }

    public function test_a_trip_is_copied_with_its_days_tiers_and_links_as_a_draft(): void
    {
        $dest = Destination::create(['name' => 'Nepal', 'slug' => 'nepal']);
        $trip = Trip::create(['title' => 'Everest Trek', 'slug' => 'everest-trek', 'destination_id' => $dest->id, 'duration_days' => 5, 'status' => 'published', 'published_at' => now()]);
        $trip->itineraryDays()->create(['day_no' => 1, 'title' => 'Fly']);
        $trip->itineraryDays()->create(['day_no' => 2, 'title' => 'Walk']);
        $trip->priceTiers()->create(['min_pax' => 1, 'max_pax' => 1, 'price_cents' => 150000]);
        $trip->departures()->create(['kind' => 'group', 'start_date' => now()->addMonth(), 'end_date' => now()->addMonth()->addDays(4), 'capacity' => 14, 'status' => 'available']);
        $region = \App\Models\Region::create(['name' => 'Khumbu', 'slug' => 'khumbu']);
        $trip->regions()->attach($region->id);

        Livewire::test(ListTrips::class)->callAction(TestAction::make('duplicate')->table($trip))->assertHasNoActionErrors();
        $copy = Trip::where('slug', 'everest-trek-copy')->firstOrFail();

        $this->assertSame('Everest Trek (copy)', $copy->title);
        $this->assertSame('draft', $copy->status);
        $this->assertNull($copy->published_at);
        $this->assertSame(['Fly', 'Walk'], $copy->itineraryDays()->orderBy('day_no')->pluck('title')->all());
        $this->assertSame(1, $copy->priceTiers()->count());
        $this->assertSame([$region->id], $copy->regions()->pluck('regions.id')->all());
        $this->assertSame(0, $copy->departures()->count());   // dates are not copied
        $this->assertSame(1, $trip->departures()->count());   // the original is untouched

        // copying again finds a free address
        Livewire::test(ListTrips::class)->callAction(TestAction::make('duplicate')->table($trip));
        $this->assertTrue(Trip::where('slug', 'everest-trek-copy-2')->exists());
    }

    public function test_a_page_a_post_and_an_activity_are_copied_with_free_root_addresses(): void
    {
        $page = Page::create(['title' => 'About', 'slug' => 'about', 'template' => 'default', 'status' => 'published']);
        Post::create(['title' => 'About copy', 'slug' => 'about-copy', 'status' => 'draft']);   // takes the address a copy of the page would use

        Livewire::test(ListPages::class)->callAction(TestAction::make('duplicate')->table($page));
        $this->assertSame('about-copy-2', Page::where('title', 'About (copy)')->value('slug'));

        $post = Post::create(['title' => 'Hello', 'slug' => 'hello', 'status' => 'published', 'tags' => ['a'], 'body' => '<p>x</p>']);
        Livewire::test(ListPosts::class)->callAction(TestAction::make('duplicate')->table($post));
        $copy = Post::where('slug', 'hello-copy')->firstOrFail();
        $this->assertSame('draft', $copy->status);
        $this->assertSame(['a'], $copy->tags);

        $dest = Destination::create(['name' => 'Bhutan', 'slug' => 'bhutan']);
        $act = \App\Models\Activity::create(['name' => 'Trekking in Bhutan', 'slug' => 'trekking-in-bhutan', 'destination_id' => $dest->id]);
        Livewire::test(ListActivities::class)->callAction(TestAction::make('duplicate')->table($act));
        $this->assertTrue(\App\Models\Activity::where('slug', 'trekking-in-bhutan-copy')->exists());
    }

    public function test_the_edit_page_has_the_button_too(): void
    {
        $trip = Trip::create(['title' => 'Solo', 'slug' => 'solo', 'destination_id' => Destination::create(['name' => 'Nepal', 'slug' => 'nepal'])->id, 'duration_days' => 3]);
        Livewire::test(EditTrip::class, ['record' => $trip->id])->assertActionExists('duplicate');
    }
}
