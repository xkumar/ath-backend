<?php

namespace Tests\Feature;

use App\Filament\Resources\Trips\Pages\EditTrip;
use App\Models\Activity;
use App\Models\Destination;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** A trip has one main activity and can also be shown on the pages of other activities (activity_trip). */
class MoreActivitiesTest extends TestCase
{
    use RefreshDatabase;

    private function world(): array
    {
        $d = Destination::create(['name' => 'Nepal', 'slug' => 'nepal']);
        $trek = Activity::create(['destination_id' => $d->id, 'name' => 'Trekking in Nepal', 'slug' => 'trekking-in-nepal']);
        $lux = Activity::create(['destination_id' => $d->id, 'name' => 'Luxury Treks', 'slug' => 'luxury-treks']);
        $mk = fn ($slug) => Trip::create(['title' => strtoupper($slug), 'slug' => $slug, 'destination_id' => $d->id, 'activity_id' => $trek->id, 'duration_days' => 5, 'status' => 'published']);
        $both = $mk('both');
        $only = $mk('only');
        $both->moreActivities()->attach($lux->id);

        return [$d, $trek, $lux, $both, $only];
    }

    public function test_the_activity_pages_list_the_main_and_the_extra_trips_once(): void
    {
        $this->world();

        $this->assertSame(['both', 'only'], array_column($this->getJson('/api/activities/trekking-in-nepal')->json('data.trips.items'), 'slug'));
        $lux = $this->getJson('/api/activities/luxury-treks')->assertOk()->json('data.trips');
        $this->assertSame(['both'], array_column($lux['items'], 'slug'));
        $this->assertSame(1, $lux['count']);
    }

    public function test_the_trip_page_still_names_only_the_main_activity(): void
    {
        $this->world();

        $this->assertSame(['name' => 'Trekking in Nepal', 'slug' => 'trekking-in-nepal'], $this->getJson('/api/trips/both')->json('data.activity'));
    }

    public function test_the_destination_page_shows_the_trip_under_every_activity_it_is_on(): void
    {
        $this->world();
        $acts = collect($this->getJson('/api/destinations/nepal')->assertOk()->json('data.activities'))->keyBy('slug');

        $this->assertSame(2, $acts['trekking-in-nepal']['count']);
        $this->assertSame(['both'], array_column($acts['luxury-treks']['trips'], 'slug'));
    }

    public function test_find_trips_lists_every_activity_of_a_trip_main_one_first(): void
    {
        $this->world();
        $trips = collect($this->getJson('/api/pages/find-trips')->assertOk()->json('data.data.trips'))->keyBy('slug');

        $this->assertSame(['Trekking in Nepal', 'Luxury Treks'], $trips['both']['activities']);
        $this->assertSame('Trekking in Nepal', $trips['both']['activity']);
        $this->assertSame(['Trekking in Nepal'], $trips['only']['activities']);
    }

    public function test_the_site_map_lists_the_trip_under_each_activity(): void
    {
        $this->world();
        $d = collect($this->getJson('/api/site-map')->assertOk()->json('data.destinations'))->firstWhere('name', 'Nepal');
        $acts = collect($d['activities'])->keyBy('name');

        $this->assertCount(2, $acts['Trekking in Nepal']['trips']);
        $this->assertSame(['BOTH'], array_column($acts['Luxury Treks']['trips'], 'title'));
        $this->assertSame([], $d['more_trips']);   // a trip on an activity of the destination is not listed again as a loose trip
    }

    public function test_the_trip_form_saves_the_extra_activities_and_does_not_offer_the_main_one(): void
    {
        [, $trek, $lux, $both] = $this->world();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $day = Activity::create(['destination_id' => $trek->destination_id, 'name' => 'Day trips', 'slug' => 'day-trips']);

        $form = Livewire::test(EditTrip::class, ['record' => $both->getKey()])->assertSuccessful();
        $options = $form->instance()->form->getFlatComponents()['moreActivities'] ?? null;
        $this->assertNotNull($options);
        $this->assertEqualsCanonicalizing(['Luxury Treks', 'Day trips'], array_values($options->getOptions()));   // not "Trekking in Nepal": that one is the main activity

        $form->fillForm(['booking_provider' => null, 'moreActivities' => [$lux->id, $day->id]])->call('save')->assertHasNoFormErrors();
        $this->assertEqualsCanonicalizing([$lux->id, $day->id], $both->fresh()->moreActivities->pluck('id')->all());
    }
}
