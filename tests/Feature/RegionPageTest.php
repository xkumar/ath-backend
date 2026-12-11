<?php

namespace Tests\Feature;

use App\Filament\Resources\Regions\Pages\ManageRegions;
use App\Models\Activity;
use App\Models\Destination;
use App\Models\Region;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** A region page (/everest-region-treks/) is the general activity page for the trips of the region: /api/regions/{slug}. */
class RegionPageTest extends TestCase
{
    use RefreshDatabase;

    private function world(): array
    {
        $d = Destination::create(['name' => 'Nepal', 'slug' => 'nepal']);
        $a = Activity::create(['destination_id' => $d->id, 'name' => 'Trekking in Nepal', 'slug' => 'trekking-in-nepal']);
        $r = Region::create(['name' => 'Everest Region', 'slug' => 'everest-region-treks', 'intro' => 'High.', 'body' => '<p>More.</p>', 'destination_id' => $d->id, 'activity_id' => $a->id,
            'content' => [['title' => 'Seasons', 'text' => 'Spring and autumn.'], ['title' => '', 'text' => 'dropped']], 'faqs' => [['question' => 'Hard?', 'answer' => 'Yes.']]]);
        $mk = fn ($slug, $status = 'published') => Trip::create(['title' => strtoupper($slug), 'slug' => $slug, 'destination_id' => $d->id, 'activity_id' => $a->id, 'duration_days' => 5, 'status' => $status, 'wetravel_ref' => '1']);
        $r->trips()->attach([$mk('ebc')->id => ['sort' => 2], $mk('gokyo')->id => ['sort' => 1], $mk('draft', 'draft')->id => ['sort' => 3]]);
        $mk('other');   // not in the region

        return [$r, $a];
    }

    public function test_the_region_page_has_the_shape_of_an_activity_page_without_regions(): void
    {
        $this->world();
        $j = $this->getJson('/api/regions/everest-region-treks')->assertOk()->json('data');

        $this->assertSame('Everest Region Treks', $j['name']);
        $this->assertSame(['name' => 'Trekking in Nepal', 'slug' => 'trekking-in-nepal'], $j['parent']);   // the breadcrumb: Home, Nepal, Trekking in Nepal
        $this->assertSame(['name' => 'Nepal', 'slug' => 'nepal'], $j['destination']);
        $this->assertSame('High.', $j['lead']);
        $this->assertSame('<p>More.</p>', $j['body']);
        $this->assertSame([], $j['regions']['items']);
        // the published trips of the region in the order set on the region; a draft and a trip of another region are not listed
        $this->assertSame(['gokyo', 'ebc'], array_column($j['trips']['items'], 'slug'));
        $this->assertSame(2, $j['trips']['count']);
        $this->assertSame('All Everest Region Treks', $j['trips']['heading']);
        $this->assertSame([['title' => 'Seasons', 'title_html' => 'Seasons', 'text' => '<p>Spring and autumn.</p>']], $j['content']['items']);
        $this->assertSame([['question' => 'Hard?', 'question_html' => 'Hard?', 'answer' => '<p>Yes.</p>']], $j['faqs']);
    }

    public function test_an_unknown_region_is_not_found_and_regions_are_listed_and_in_the_sitemap(): void
    {
        $this->world();

        $this->getJson('/api/regions/nowhere')->assertNotFound();
        $this->assertSame(['everest-region-treks'], $this->getJson('/api/regions')->json('data'));
        $this->assertContains('/everest-region-treks/', array_column($this->getJson('/api/sitemap')->json('data'), 'path'));
    }

    public function test_a_region_is_edited_in_the_admin_with_its_page_text(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');
        [$r] = $this->world();

        Livewire::test(ManageRegions::class)->assertSee('Everest Region')
            ->callTableAction('edit', $r, ['intro' => 'New lead.', 'trips_heading' => 'Every Everest trek', 'content' => [['title' => 'Seasons', 'text' => 'Spring.']], 'faqs' => [['question' => 'Visa?', 'answer' => 'Yes.']]])->assertHasNoTableActionErrors();

        $j = $this->getJson('/api/regions/everest-region-treks')->json('data');
        $this->assertSame('New lead.', $j['lead']);
        $this->assertSame('Every Everest trek', $j['trips']['heading']);
        $this->assertSame('Visa?', $j['faqs'][0]['question']);
    }
}
