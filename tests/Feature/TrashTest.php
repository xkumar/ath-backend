<?php

namespace Tests\Feature;

use App\Filament\Resources\Pages\Pages\EditPage;
use App\Filament\Resources\Pages\Pages\ListPages;
use App\Filament\Resources\Posts\Pages\ListPosts;
use App\Filament\Resources\Trips\Pages\EditTrip;
use App\Filament\Resources\Trips\Pages\ListTrips;
use App\Models\Booking;
use App\Models\Page;
use App\Models\Post;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\TestDataSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Trips, blog posts and pages: Draft, Published or Trashed, and deleted permanently from the trash. */
class TrashTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ReferenceDataSeeder::class, TestDataSeeder::class]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
    }

    public function test_a_trip_goes_to_the_trash_comes_back_and_is_deleted_permanently(): void
    {
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();

        Livewire::test(ListTrips::class)->callAction(TestAction::make('delete')->table($trip));
        $this->assertTrue($trip->fresh()->trashed() ?? Trip::onlyTrashed()->whereKey($trip->id)->exists());

        // the trash is only shown when "Trashed" is chosen, and it is called Trashed in the status column
        Livewire::test(ListTrips::class)->assertCanNotSeeTableRecords([$trip]);
        Livewire::test(ListTrips::class)->filterTable('state', 'trashed')->assertCanSeeTableRecords([$trip])->assertTableColumnStateSet('status', 'trashed', $trip);

        Livewire::test(ListTrips::class)->filterTable('state', 'trashed')->callAction(TestAction::make('restore')->table($trip));
        $this->assertFalse(Trip::withTrashed()->find($trip->id)->trashed());

        $trip->delete();
        Livewire::test(ListTrips::class)->filterTable('state', 'trashed')->callAction(TestAction::make('forceDelete')->table($trip));
        $this->assertNull(Trip::withTrashed()->find($trip->id), 'gone for good');
    }

    public function test_the_state_filter_shows_draft_published_and_trashed(): void
    {
        $draft = Trip::where('slug', 'langtang-valley-trek')->first();
        $draft->update(['status' => 'draft']);
        $live = Trip::where('slug', 'everest-base-camp-trek')->first();
        $live->update(['status' => 'published']);

        Livewire::test(ListTrips::class)->filterTable('state', 'draft')->assertCanSeeTableRecords([$draft])->assertCanNotSeeTableRecords([$live]);
        Livewire::test(ListTrips::class)->filterTable('state', 'published')->assertCanSeeTableRecords([$live])->assertCanNotSeeTableRecords([$draft]);
        $this->assertArrayNotHasKey('archived', \App\Support\Options::TRIP_STATUS);
    }

    public function test_a_trip_with_bookings_cannot_be_deleted_permanently_and_stays_in_the_trash(): void
    {
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        Booking::create([
            'reference' => 'ATH-T9', 'trip_id' => $trip->id, 'provider' => 'hbl', 'pax' => 2, 'lead_name' => 'Anna Keller', 'lead_email' => 'anna@example.com',
            'total_cents' => 305000, 'deposit_cents' => 61000, 'snapshot' => ['trip' => 'x'], 'terms_accepted_at' => now(), 'terms_accepted_ip' => '203.0.113.9',
        ]);
        $trip->delete();

        Livewire::test(ListTrips::class)->filterTable('state', 'trashed')->callAction(TestAction::make('forceDelete')->table($trip));

        $this->assertTrue(Trip::onlyTrashed()->whereKey($trip->id)->exists(), 'kept: the bookings need it');
        $this->assertSame(1, Booking::where('trip_id', $trip->id)->count());
    }

    public function test_the_edit_page_moves_to_the_trash_and_deletes_permanently(): void
    {
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        Livewire::test(EditTrip::class, ['record' => $trip->id])->callAction('delete');
        $this->assertTrue(Trip::onlyTrashed()->whereKey($trip->id)->exists());

        Livewire::test(EditTrip::class, ['record' => $trip->id])->callAction('forceDelete');
        $this->assertNull(Trip::withTrashed()->find($trip->id));
    }

    public function test_posts_and_pages_can_be_deleted_permanently_from_their_lists(): void
    {
        $post = Post::create(['title' => 'A post', 'slug' => 'a-post', 'status' => 'draft']);
        $page = Page::create(['title' => 'A page', 'slug' => 'a-page', 'template' => 'default', 'status' => 'draft']);

        Livewire::test(ListPosts::class)->callAction(TestAction::make('delete')->table($post));
        Livewire::test(ListPosts::class)->filterTable('state', 'trashed')->callAction(TestAction::make('forceDelete')->table($post));
        $this->assertNull(Post::withTrashed()->find($post->id));

        Livewire::test(ListPages::class)->callAction(TestAction::make('delete')->table($page));
        Livewire::test(ListPages::class)->filterTable('state', 'trashed')->callAction(TestAction::make('forceDelete')->table($page));
        $this->assertNull(Page::withTrashed()->find($page->id));
    }

    public function test_the_old_archived_state_is_a_draft_now(): void
    {
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        \Illuminate\Support\Facades\DB::table('trips')->where('id', $trip->id)->update(['status' => 'archived']);
        (require base_path('database/migrations/2026_12_14_100001_trip_status_draft_published_only.php'))->up();
        $this->assertSame('draft', $trip->fresh()->status);
    }
}
