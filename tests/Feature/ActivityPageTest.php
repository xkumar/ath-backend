<?php

namespace Tests\Feature;

use App\Filament\Resources\Activities\Pages\EditActivity;
use App\Models\Activity;
use App\Models\Destination;
use App\Models\Region;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The activity landing page (docs/mockups/activity.html): /api/activities/{slug}. */
class ActivityPageTest extends TestCase
{
    use RefreshDatabase;

    private function world(): array
    {
        $d = Destination::create(['name' => 'Nepal', 'slug' => 'nepal']);
        $a = Activity::create(['destination_id' => $d->id, 'name' => 'Trekking in Nepal', 'slug' => 'trekking-in-nepal', 'intro' => 'Lead.', 'body' => '<p>More text.</p>',
            'content' => [['title' => 'Why', 'text' => 'Because.'], ['title' => '', 'text' => 'dropped']], 'faqs' => [['question' => 'When?', 'answer' => 'Spring.']]]);
        $everest = Region::create(['name' => 'Everest Region', 'slug' => 'everest-region-treks', 'intro' => 'High.']);
        $empty = Region::create(['name' => 'Dolpo Region', 'slug' => 'dolpo-region-treks']);
        $mk = fn ($slug, $status = 'published', $act = null) => Trip::create(['title' => strtoupper($slug), 'slug' => $slug, 'destination_id' => $d->id, 'activity_id' => ($act ?? $a)->id, 'duration_days' => 5, 'status' => $status, 'wetravel_ref' => '1']);
        $t1 = $mk('t1'); $t2 = $mk('t2'); $mk('draft', 'draft');
        $other = Activity::create(['destination_id' => $d->id, 'name' => 'Day trips in Nepal', 'slug' => 'day-trips-in-nepal']);
        $mk('day', 'published', $other);
        $everest->trips()->attach([$t1->id, $t2->id]);
        $a->update(['region_ids' => [$everest->id, $empty->id]]);

        return [$a, $other, $everest];
    }

    public function test_the_page_has_its_text_regions_trips_content_and_faqs(): void
    {
        $this->world();
        $j = $this->getJson('/api/activities/trekking-in-nepal')->assertOk()->json('data');

        $this->assertSame('Trekking in Nepal', $j['name']);
        $this->assertSame(['name' => 'Nepal', 'slug' => 'nepal'], $j['destination']);
        $this->assertSame('Lead.', $j['lead']);
        $this->assertSame('<p>More text.</p>', $j['body']);
        // only this activity's published trips; a draft and another activity's trip are not listed
        $this->assertSame(['t1', 't2'], array_column($j['trips']['items'], 'slug'));
        $this->assertSame(2, $j['trips']['count']);
        $this->assertSame('All Trekking in Nepal trips', $j['trips']['heading']);   // the default when no heading is set
        // a region is listed with the number of this activity's trips in it, at the root address; a region without trips is left out
        $this->assertSame([['name' => 'Everest Region', 'slug' => 'everest-region-treks', 'url' => '/everest-region-treks/', 'intro' => 'High.', 'image' => null, 'count' => 2]], $j['regions']['items']);
        $this->assertSame([['title' => 'Why', 'title_html' => 'Why', 'text' => 'Because.']], $j['content']['items']);   // an unfinished block is dropped
        $this->assertSame([['question' => 'When?', 'question_html' => 'When?', 'answer' => 'Spring.']], $j['faqs']);
    }

    public function test_an_activity_without_regions_has_no_regions_section(): void
    {
        [, $other] = $this->world();

        $j = $this->getJson('/api/activities/day-trips-in-nepal')->assertOk()->json('data');
        $this->assertSame([], $j['regions']['items']);
        $this->assertSame(['day'], array_column($j['trips']['items'], 'slug'));
        $this->assertSame([], $j['faqs']);
    }

    public function test_an_inactive_or_unknown_activity_is_not_found_and_the_list_and_sitemap_have_the_active_ones(): void
    {
        [, $other] = $this->world();
        $other->update(['is_active' => false]);

        $this->getJson('/api/activities/day-trips-in-nepal')->assertNotFound();
        $this->getJson('/api/activities/nowhere')->assertNotFound();
        $this->assertSame(['trekking-in-nepal'], $this->getJson('/api/activities')->json('data'));
        $this->assertContains('/trekking-in-nepal/', array_column($this->getJson('/api/sitemap')->json('data'), 'path'));
    }

    public function test_the_landing_page_fields_can_be_edited_in_the_admin(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');
        [$a, , $everest] = $this->world();

        Livewire::test(EditActivity::class, ['record' => $a->id])->assertSee('Regions')->assertSee('FAQs')
            ->fillForm(['intro' => 'New lead.', 'regions_heading' => 'Where to trek', 'region_ids' => [$everest->id], 'trips_heading' => 'Every trek',
                'content' => [['title' => 'Permits', 'text' => 'We arrange them.']], 'faqs' => [['question' => 'Visa?', 'answer' => 'Yes.']]])
            ->call('save')->assertHasNoFormErrors();

        $j = $this->getJson('/api/activities/trekking-in-nepal')->json('data');
        $this->assertSame('New lead.', $j['lead']);
        $this->assertSame('Where to trek', $j['regions']['heading']);
        $this->assertSame('Every trek', $j['trips']['heading']);
        $this->assertSame('Permits', $j['content']['items'][0]['title']);
        $this->assertSame('Visa?', $j['faqs'][0]['question']);
    }
}
