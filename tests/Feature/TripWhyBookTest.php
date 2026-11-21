<?php

namespace Tests\Feature;

use App\Filament\Resources\Trips\Pages\EditTrip;
use App\Models\Destination;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The "Why book" tab of the trip editor: a title, points (rich text) and a highlighted closing text, shown after the "Need help booking" card of the Departures section. */
class TripWhyBookTest extends TestCase
{
    use RefreshDatabase;

    private function trip(array $extra = []): Trip
    {
        $d = Destination::create(['name' => 'Nepal', 'slug' => 'nepal']);

        return Trip::create(['title' => 'Everest Base Camp Trek', 'slug' => 'ebc', 'destination_id' => $d->id, 'duration_days' => 14, 'status' => 'published', 'wetravel_ref' => '1'] + $extra);
    }

    public function test_a_trip_with_nothing_in_the_tab_has_no_section(): void
    {
        $this->trip();
        $this->assertNull($this->getJson('/api/trips/ebc')->json('data.why_book'));

        // empty rich text (an empty paragraph) counts as nothing
        Trip::where('slug', 'ebc')->update(['why_points' => json_encode([['text' => '<p></p>']]), 'why_note' => '<p></p>']);
        $this->assertNull($this->getJson('/api/trips/ebc')->json('data.why_book'));
    }

    public function test_the_title_points_and_note_reach_the_trip_page_and_an_empty_title_gets_the_default(): void
    {
        $this->trip(['why_title' => 'Why us?', 'why_points' => [['text' => '<p>Locally owned since <strong>2006</strong>.</p>'], ['text' => '<p></p>'], ['text' => '<p>Honest pricing.</p>']], 'why_note' => '<p>Travel with us.</p>']);

        $w = $this->getJson('/api/trips/ebc')->json('data.why_book');
        $this->assertSame('Why us?', $w['title']);
        $this->assertSame(['<p>Locally owned since <strong>2006</strong>.</p>', '<p>Honest pricing.</p>'], $w['points']);   // an empty point is dropped
        $this->assertSame('<p>Travel with us.</p>', $w['note']);

        Trip::where('slug', 'ebc')->update(['why_title' => null, 'why_note' => null]);
        $w = $this->getJson('/api/trips/ebc')->json('data.why_book');
        $this->assertSame('Why book the Everest Base Camp Trek with Nepal’s leading trekking agency?', $w['title']);
        $this->assertNull($w['note']);
    }

    public function test_the_tab_is_filled_in_the_trip_editor(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');
        $trip = $this->trip();

        Livewire::test(EditTrip::class, ['record' => $trip->id])->assertSee('Why book')
            ->fillForm(['why_title' => 'Why Ace?', 'why_points' => [['text' => '<p>First</p>'], ['text' => '<p>Second</p>']], 'why_note' => '<p>The end.</p>'])
            ->call('save')->assertHasNoFormErrors();

        $w = $this->getJson('/api/trips/ebc')->json('data.why_book');
        $this->assertSame('Why Ace?', $w['title']);
        $this->assertCount(2, $w['points']);
        $this->assertStringContainsString('The end.', $w['note']);
    }
}
