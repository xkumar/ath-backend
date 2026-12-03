<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\TeamMember;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ViewOnSiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_and_edit_pages_have_a_view_button_to_the_site(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $page = Page::create(['title' => 'Hello', 'slug' => 'hello', 'template' => 'default', 'status' => 'published']);
        $member = TeamMember::create(['name' => 'Raj', 'slug' => 'raj', 'is_active' => true]);
        $site = rtrim(config('app.frontend_url'), '/');

        Livewire::test(\App\Filament\Resources\Pages\Pages\ListPages::class)->assertTableActionExists('view-on-site')
            ->assertTableActionHasUrl('view-on-site', $site.'/hello/', $page);
        Livewire::test(\App\Filament\Resources\TeamMembers\Pages\ListTeamMembers::class)->assertTableActionHasUrl('view-on-site', $site.'/team/raj/', $member);
        Livewire::test(\App\Filament\Resources\Pages\Pages\EditPage::class, ['record' => $page->id])->assertActionExists('view-on-site');

        // the trips list has its View and Edit links under each title, with the status right after the title
        $nepal = \App\Models\Destination::firstOrCreate(['slug' => 'nepal'], ['name' => 'Nepal']);
        $activity = \App\Models\Activity::firstOrCreate(['slug' => 'trekking-in-nepal'], ['name' => 'Trekking', 'destination_id' => $nepal->id]);
        $trip = \App\Models\Trip::create(['title' => 'List Trek', 'slug' => 'list-trek', 'status' => 'published', 'destination_id' => $nepal->id, 'activity_id' => $activity->id, 'duration_days' => 5]);
        $list = Livewire::test(\App\Filament\Resources\Trips\Pages\ListTrips::class)
            ->assertSeeHtml('href="'.$site.$trip->getMenuUrl().'"')
            ->assertSeeHtml('href="'.\App\Filament\Resources\Trips\TripResource::getUrl('edit', ['record' => $trip]).'"');
        $this->assertSame(['title', 'status', 'destination.name'], array_slice(array_keys($list->instance()->getTable()->getColumns()), 0, 3));
    }

    public function test_the_category_list_has_view_edit_and_duplicate_and_view_only_for_categories_with_a_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $with = \App\Models\PostCategory::where('slug', 'ask-an-expert')->firstOrFail();
        $without = \App\Models\PostCategory::where('slug', 'festival')->firstOrFail();
        $site = rtrim(config('app.frontend_url'), '/');

        Livewire::test(\App\Filament\Resources\PostCategories\Pages\ManagePostCategories::class)
            ->assertTableActionVisible('view-on-site', $with)->assertTableActionHasUrl('view-on-site', $site.'/category/ask-an-expert/', $with)
            ->assertTableActionHidden('view-on-site', $without)
            ->assertTableActionExists('edit')->assertTableActionExists('duplicate');
    }

    public function test_the_posts_list_shows_the_newest_first_with_view_and_edit_under_the_title_and_no_picture(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        \App\Models\Post::query()->forceDelete();
        $old = \App\Models\Post::create(['title' => 'Old', 'slug' => 'old-one', 'status' => 'published', 'published_at' => now()->subYear()]);
        $new = \App\Models\Post::create(['title' => 'New', 'slug' => 'new-one', 'status' => 'published', 'published_at' => now()->subDay()]);
        $draft = \App\Models\Post::create(['title' => 'Draft', 'slug' => 'draft-one', 'status' => 'draft']);

        $list = Livewire::test(\App\Filament\Resources\Posts\Pages\ListPosts::class)
            ->assertCanSeeTableRecords([$draft, $new, $old], inOrder: true)
            ->assertSeeHtml('href="'.\App\Filament\Resources\Posts\PostResource::getUrl('edit', ['record' => $new]).'"')
            ->assertSeeHtml('href="'.rtrim(config('app.frontend_url'), '/').$new->getMenuUrl().'"');
        $this->assertSame(['title', 'status', 'category.name', 'published_at', 'import_report'], array_keys($list->instance()->getTable()->getColumns()));
    }
}
