<?php

namespace Tests\Feature;

use App\Filament\Resources\Trips\Pages\EditTrip;
use App\Models\Departure;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ImportTripTest extends TestCase
{
    use RefreshDatabase;

    private function import(): void
    {
        $this->artisan('trips:import', ['file' => database_path('imports/everest-base-camp-trek.json'), '--region' => 'Everest Region'])->assertExitCode(0);
    }

    public function test_ebc_import_is_complete_and_repeatable(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $this->import();
        $trip = Trip::where('slug', 'everest-base-camp-trek')->firstOrFail();
        $trip->departures()->create(['start_date' => '2027-03-01', 'end_date' => '2027-03-14']);

        $this->import();   // second run must not duplicate anything

        $trip->refresh();
        $this->assertSame(1, Trip::count());
        $this->assertSame(14, $trip->itineraryDays()->count());
        $this->assertSame(4, $trip->priceTiers()->count());
        $this->assertSame(155000, $trip->priceTiers()->orderBy('min_pax')->first()->price_cents);
        $this->assertSame(83, $trip->faqs()->count());
        $this->assertSame(1, Departure::count(), 'departures must be left alone');
        $this->assertSame('wetravel', $trip->booking_provider);
        $this->assertSame('66225435', $trip->wetravel_ref);
        $this->assertSame(5555, $trip->max_altitude_m);
        $this->assertSame('Strenuous', $trip->difficulty_name);
        $this->assertSame(4, $trip->difficulty_level);
        $this->assertSame('Trekking/Hiking', $trip->activity_label);
        $this->assertStringContainsString('3-star hotel', (string) $trip->accommodation_tip);
        $this->assertStringContainsString('Breakfasts', (string) $trip->meals_tip);
        $this->assertSame('Everest Region', $trip->regions->first()->name);
        $this->assertCount(17, $trip->elevation_profile);
        $this->assertSame(0, \App\Models\Review::count() - \App\Models\Review::distinct('name', 'title')->count());

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');
        Livewire::test(EditTrip::class, ['record' => $trip->id])->assertSuccessful();
    }
}
