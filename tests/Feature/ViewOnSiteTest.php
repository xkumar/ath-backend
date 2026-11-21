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
        Livewire::test(\App\Filament\Resources\Trips\Pages\ListTrips::class)->assertTableActionExists('view-on-site');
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
}
