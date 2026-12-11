<?php

namespace Tests\Feature;

use App\Filament\Resources\Destinations\Pages\EditDestination;
use App\Models\Activity;
use App\Models\Destination;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The destination landing page (docs/mockups/destination-bhutan.html): /api/destinations/{slug}. */
class DestinationPageTest extends TestCase
{
    use RefreshDatabase;

    private function world(): array
    {
        $d = Destination::create(['name' => 'Bhutan', 'slug' => 'bhutan', 'intro' => 'The last kingdom.', 'body' => '<p>First paragraph.</p><p>Second <strong>paragraph</strong>.</p>', 'guide' => [['icon' => 'ui-phone', 'title' => 'SIM cards', 'text' => 'Easy.'], ['title' => '', 'text' => 'dropped']], 'faqs' => [['question' => 'Guide needed?', 'answer' => 'Yes.']]]);
        $hike = Activity::create(['destination_id' => $d->id, 'name' => 'Trekking in Bhutan', 'slug' => 'trekking-in-bhutan', 'intro' => 'Remote trails.']);
        Activity::create(['destination_id' => $d->id, 'name' => 'Empty activity', 'slug' => 'empty-activity']);
        $mk = fn ($slug, $activity, $status = 'published') => Trip::create(['title' => strtoupper($slug), 'slug' => $slug, 'destination_id' => $d->id, 'activity_id' => $activity?->id, 'duration_days' => 5, 'status' => $status, 'wetravel_ref' => '1']);

        return [$d, $hike, $mk('a', $hike), $mk('b', null), $mk('c', $hike, 'draft')];
    }

    public function test_the_page_has_its_text_trips_activities_guide_and_faqs(): void
    {
        [$d, , $a, $b] = $this->world();
        $j = $this->getJson('/api/destinations/bhutan')->assertOk()->json('data');

        $this->assertSame('Bhutan', $j['name']);
        $this->assertSame('The last kingdom.', $j['lead']);
        $this->assertSame('<p>First paragraph.</p><p>Second <strong>paragraph</strong>.</p>', $j['body']);
        $this->assertSame(['a', 'b'], array_column($j['featured'], 'slug'));   // nothing picked: the trips of the destination; a draft is never shown
        // an activity is listed with its published trips only; one without trips is left out
        $this->assertSame(['trekking-in-bhutan'], array_column($j['activities'], 'slug'));
        $this->assertSame(1, $j['activities'][0]['count']);
        $this->assertSame('Remote trails.', $j['activities'][0]['intro']);
        $this->assertSame('/trekking-in-bhutan/', $j['activities'][0]['url']);
        $this->assertSame([['icon' => 'ui-phone', 'title' => 'SIM cards', 'title_html' => 'SIM cards', 'text' => 'Easy.']], $j['guide']['items']);   // an unfinished topic is dropped
        $this->assertSame([['question' => 'Guide needed?', 'question_html' => 'Guide needed?', 'answer' => 'Yes.']], $j['faqs']);
        // a question written in the editor loses its paragraph, and search engines get the words only
        $d->update(['faqs' => [['question' => '<p>Is a <strong>guide</strong> needed &amp; why?</p>', 'answer' => '<p>Yes.</p>']]]);
        $faq = $this->getJson('/api/destinations/bhutan')->json('data.faqs.0');
        $this->assertSame('Is a guide needed & why?', $faq['question']);
        $this->assertSame('Is a <strong>guide</strong> needed &amp; why?', $faq['question_html']);
        $this->assertArrayHasKey('blog', $j);
        $this->assertArrayHasKey('reviews', $j);
    }

    public function test_an_activity_shows_at_most_six_cards_but_counts_all_its_trips(): void
    {
        [$d, $hike] = $this->world();
        foreach (range(1, 8) as $i) {
            Trip::create(['title' => "T$i", 'slug' => "t$i", 'destination_id' => $d->id, 'activity_id' => $hike->id, 'duration_days' => 5, 'status' => 'published', 'wetravel_ref' => '1']);
        }
        $a = $this->getJson('/api/destinations/bhutan')->json('data.activities.0');

        $this->assertCount(6, $a['trips']);
        $this->assertSame(9, $a['count']);   // the 8 new trips and trip "a"
    }

    public function test_featured_trips_picked_in_the_admin_are_shown_in_that_order(): void
    {
        [$d, , $a, $b] = $this->world();
        $d->update(['featured_trip_ids' => [$b->id, $a->id]]);

        $this->assertSame(['b', 'a'], array_column($this->getJson('/api/destinations/bhutan')->json('data.featured'), 'slug'));
    }

    public function test_an_inactive_or_unknown_destination_is_not_found_and_the_list_has_the_active_ones(): void
    {
        $this->world();
        Destination::create(['name' => 'Hidden', 'slug' => 'hidden', 'is_active' => false]);

        $this->getJson('/api/destinations/hidden')->assertNotFound();
        $this->getJson('/api/destinations/nowhere')->assertNotFound();
        $this->assertSame(['bhutan'], $this->getJson('/api/destinations')->json('data'));
        $this->assertContains('/bhutan/', array_column($this->getJson('/api/sitemap')->json('data'), 'path'));
    }

    public function test_the_landing_page_fields_can_be_edited_in_the_admin(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');
        [$d] = $this->world();

        Livewire::test(EditDestination::class, ['record' => $d->id])->assertSee('Travel guide')->assertSee('FAQs')
            ->fillForm(['intro' => 'New lead.', 'guide' => [['icon' => 'ui-phone', 'title' => 'SIM cards', 'text' => 'Easy.']], 'faqs' => [['question' => 'Visa?', 'answer' => 'We apply for it.']]])->call('save')->assertHasNoFormErrors();

        $this->assertSame('New lead.', $this->getJson('/api/destinations/bhutan')->json('data.lead'));
        $this->assertSame('Visa?', $this->getJson('/api/destinations/bhutan')->json('data.faqs.0.question'));
    }
}
