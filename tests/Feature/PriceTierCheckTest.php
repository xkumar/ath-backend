<?php

namespace Tests\Feature;

use App\Filament\Resources\Trips\Pages\EditTrip;
use App\Models\Destination;
use App\Models\Trip;
use App\Models\User;
use App\Support\PriceTierCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** "Price per person by group size": no overlap, no gap, only the last row open-ended. */
class PriceTierCheckTest extends TestCase
{
    use RefreshDatabase;

    private function rows(array ...$r): array
    {
        return array_map(fn ($x) => ['min_pax' => $x[0], 'max_pax' => $x[1] ?? null], $r);
    }

    public function test_good_sets_pass_in_any_order(): void
    {
        $this->assertNull(PriceTierCheck::problem($this->rows([1, 1], [2, 3], [4, 9], [10, null])));
        $this->assertNull(PriceTierCheck::problem($this->rows([10, null], [4, 9], [1, 1], [2, 3])));   // the order of the rows does not matter
        $this->assertNull(PriceTierCheck::problem($this->rows([4, 6], [7, 12], [13, 20])));           // a trip with a smallest group of four
        $this->assertNull(PriceTierCheck::problem($this->rows([1, null])));
        $this->assertNull(PriceTierCheck::problem([]));
        $this->assertNull(PriceTierCheck::problem([['min_pax' => '1', 'max_pax' => '1'], ['min_pax' => '2', 'max_pax' => '']]));   // text from the form
    }

    public function test_overlaps_gaps_and_open_ends_are_named(): void
    {
        $this->assertStringContainsString('overlap', PriceTierCheck::problem($this->rows([1, 2], [2, 5], [6, 10])));
        $this->assertNotNull(PriceTierCheck::problem($this->rows([1, null], [1, 1])));
        $this->assertStringContainsString('overlap', PriceTierCheck::problem($this->rows([2, 5], [2, 5])));
        $this->assertStringContainsString('gap', PriceTierCheck::problem($this->rows([1, 1], [2, 3], [6, null])));
        $this->assertStringContainsString('4 to 5', PriceTierCheck::problem($this->rows([1, 1], [2, 3], [6, null])));
        $this->assertStringContainsString('gap', PriceTierCheck::problem($this->rows([1, 1], [3, 4])));
        $this->assertStringContainsString('Only the last row', PriceTierCheck::problem($this->rows([1, null], [5, 8])));
        $this->assertStringContainsString('lower than "From"', PriceTierCheck::problem($this->rows([5, 3])));
        $this->assertStringContainsString('1 or more', PriceTierCheck::problem($this->rows([0, 3])));
    }

    public function test_the_trip_form_refuses_bad_group_sizes_and_accepts_good_ones(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $d = Destination::create(['name' => 'Nepal', 'slug' => 'nepal']);
        $trip = Trip::create(['title' => 'Trek', 'slug' => 'trek', 'destination_id' => $d->id, 'duration_days' => 5, 'status' => 'published', 'wetravel_ref' => '1', 'group_pricing' => true]);

        Livewire::test(EditTrip::class, ['record' => $trip->id])
            ->fillForm(['priceTiers' => [['min_pax' => 1, 'max_pax' => 2, 'price_cents' => 1000], ['min_pax' => 2, 'max_pax' => 5, 'price_cents' => 900]]])
            ->call('save')->assertHasFormErrors(['priceTiers']);
        $this->assertSame(0, $trip->priceTiers()->count());   // nothing was saved

        Livewire::test(EditTrip::class, ['record' => $trip->id])
            ->fillForm(['priceTiers' => [['min_pax' => 1, 'max_pax' => 1, 'price_cents' => 1200], ['min_pax' => 2, 'max_pax' => 5, 'price_cents' => 1000], ['min_pax' => 6, 'max_pax' => null, 'price_cents' => 900]]])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame(3, $trip->priceTiers()->count());
    }
}
