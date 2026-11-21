<?php

namespace Tests\Feature;

use App\Filament\Resources\Trips\Pages\EditTrip;
use App\Models\Destination;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RelatedTripsTest extends TestCase
{
    use RefreshDatabase;

    public function test_trips_picked_in_the_editor_are_the_ones_shown_in_that_order(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');
        $dest = Destination::create(['name' => 'Nepal', 'slug' => 'nepal']);
        $mk = fn ($slug, $status = 'published') => Trip::create(['title' => strtoupper($slug), 'slug' => $slug, 'destination_id' => $dest->id, 'duration_days' => 5, 'status' => $status, 'wetravel_ref' => '1']);
        [$main, $a, $b, $c] = [$mk('main'), $mk('a'), $mk('b'), $mk('c')];
        $draft = $mk('d', 'draft');

        // nothing picked: the automatic list (same destination, not itself)
        $this->assertEqualsCanonicalizing(['a', 'b', 'c'], array_column($this->getJson('/api/trips/main')->json('data.related'), 'slug'));

        Livewire::test(EditTrip::class, ['record' => $main->id])->assertSee('Extras')
            ->fillForm(['relatedTripIds' => [$c->id, $a->id, $draft->id]])->call('save')->assertHasNoFormErrors();

        // picked trips only, in the order picked; a draft is not shown
        $this->assertSame(['c', 'a'], array_column($this->getJson('/api/trips/main')->json('data.related'), 'slug'));
        $this->assertSame([$c->id, $a->id, $draft->id], $main->fresh()->relatedTrips()->orderBy('related_trips.sort')->pluck('trips.id')->all());
    }
}
