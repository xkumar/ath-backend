<?php

namespace Tests\Feature;

use App\Filament\Resources\Trips\Pages\EditTrip;
use App\Models\Departure;
use App\Models\Trip;
use App\Models\User;
use App\Support\Dates;
use App\Support\DepartureSync;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\TestDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** Departure dates must be the same in the database, the API (website) and the admin calendar, at any hour of the day. */
class DepartureDatesTest extends TestCase
{
    use RefreshDatabase;

    private Trip $trip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ReferenceDataSeeder::class, TestDataSeeder::class]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->trip = Trip::where('slug', 'langtang-valley-trek')->first();   // 9 days, no departures
        $this->trip->departures()->forceDelete();
        // these tests are about "started before today": the booking deadline (3 days by default) has its own test
        $this->trip->update(['booking_deadline_days' => 0]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function apiDates(): array
    {
        return array_column($this->getJson('/api/trips/'.$this->trip->slug)->json('data.departures'), 'start');
    }

    private function dbDates(): array
    {
        return $this->trip->departures()->get()->map(fn ($d) => $d->start_date->toDateString())->all();
    }

    private function adminDates(): array
    {
        $state = Livewire::test(EditTrip::class, ['record' => $this->trip->id])->get('data.departure_dates');

        return array_values($state);
    }

    public function test_today_is_the_day_in_nepal_not_the_server_utc_day(): void
    {
        Carbon::setTestNow('2026-11-09 19:00:00');   // 7 pm UTC = 12:45 am on 10 Nov in Nepal
        $this->assertSame('2026-11-09', now()->toDateString());
        $this->assertSame('2026-11-10', Dates::today());

        Carbon::setTestNow('2026-11-10 17:44:00');   // 11:29 pm on 10 Nov in Nepal
        $this->assertSame('2026-11-10', Dates::today());
        Carbon::setTestNow('2026-11-10 18:15:00');   // 12:00 am on 11 Nov in Nepal
        $this->assertSame('2026-11-11', Dates::today());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('boundaries')]
    public function test_api_and_admin_hide_exactly_the_departures_that_started_before_today_in_nepal(string $utcNow, string $nepalToday): void
    {
        Carbon::setTestNow($utcNow);
        foreach (['2026-11-08', '2026-11-09', '2026-11-10', '2026-11-11', '2026-11-12'] as $d) {
            $this->trip->departures()->create(['start_date' => $d, 'end_date' => Carbon::parse($d)->addDays(8)->toDateString(), 'capacity' => 14, 'status' => 'available', 'kind' => 'group']);
        }
        $expected = array_values(array_filter(['2026-11-08', '2026-11-09', '2026-11-10', '2026-11-11', '2026-11-12'], fn ($d) => $d >= $nepalToday));

        $this->assertSame($nepalToday, Dates::today());
        $this->assertSame($expected, $this->apiDates(), 'website list');
        $this->assertSame($expected, $this->adminDates(), 'admin calendar');
    }

    public static function boundaries(): array
    {
        return [
            'just after midnight in Nepal (UTC still the day before)' => ['2026-11-09 19:00:00', '2026-11-10'],
            'late evening in Nepal' => ['2026-11-10 17:30:00', '2026-11-10'],
            'just after Nepal midnight' => ['2026-11-10 18:30:00', '2026-11-11'],
            'midday UTC' => ['2026-11-10 12:00:00', '2026-11-10'],
            'new year in Nepal while still 31 Dec in UTC' => ['2026-12-31 19:00:00', '2027-01-01'],
        ];
    }

    public function test_the_same_dates_everywhere_after_saving_from_the_calendar(): void
    {
        Carbon::setTestNow('2026-11-09 19:00:00');   // 10 Nov in Nepal
        $picked = ['2026-11-10', '2026-11-30', '2026-12-31', '2027-01-01', '2027-02-28', '2027-03-01', '2028-02-29', '2028-03-01', '2030-12-31'];

        Livewire::test(EditTrip::class, ['record' => $this->trip->id])->set('data.departure_dates', $picked)->call('save')->assertHasNoFormErrors();

        $this->assertSame($picked, $this->dbDates(), 'database');
        $this->assertSame($picked, $this->apiDates(), 'website');
        $this->assertSame($picked, $this->adminDates(), 'admin calendar after reload');
    }

    public function test_yesterday_in_nepal_cannot_be_added_and_is_left_alone(): void
    {
        Carbon::setTestNow('2026-11-09 19:00:00');   // 10 Nov in Nepal
        $this->trip->departures()->create(['start_date' => '2026-11-09', 'end_date' => '2026-11-17', 'capacity' => 14, 'status' => 'available', 'kind' => 'group']);

        $r = DepartureSync::apply($this->trip, ['2026-11-09', '2026-11-10']);   // asking for yesterday and today

        $this->assertSame(['2026-11-09', '2026-11-10'], $this->dbDates());          // the old one stays, today is added
        $this->assertSame(1, $r['created']);
        DepartureSync::apply($this->trip, []);                                      // unpicking everything...
        $this->assertSame(['2026-11-09'], $this->dbDates(), 'a departure that has already started is never deleted');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('durations')]
    public function test_end_date_is_start_plus_days_minus_one_across_month_year_and_leap_boundaries(int $days): void
    {
        Carbon::setTestNow('2026-11-10 06:00:00');
        $this->trip->update(['duration_days' => $days]);
        $starts = ['2026-11-30', '2026-12-31', '2027-02-27', '2028-02-28', '2028-12-30'];

        DepartureSync::apply($this->trip->fresh(), $starts);

        foreach ($this->trip->departures()->get() as $d) {
            $this->assertSame(Carbon::parse($d->start_date)->addDays($days - 1)->toDateString(), $d->end_date->toDateString(), "{$d->start_date->toDateString()} with {$days} days");
        }
        $api = collect($this->getJson('/api/trips/'.$this->trip->slug)->json('data.departures'))->keyBy('start');
        foreach ($starts as $s) {
            $this->assertSame(Carbon::parse($s)->addDays($days - 1)->toDateString(), $api[$s]['end']);
        }
    }

    public static function durations(): array
    {
        return [[1], [2], [9], [14], [30], [63]];
    }

    public function test_changing_the_trip_length_moves_every_end_date_everywhere(): void
    {
        Carbon::setTestNow('2026-11-10 06:00:00');
        DepartureSync::apply($this->trip, ['2026-12-01', '2026-12-20']);

        Livewire::test(EditTrip::class, ['record' => $this->trip->id])->fillForm(['duration_days' => 12])->call('save')->assertHasNoFormErrors();

        $api = collect($this->getJson('/api/trips/'.$this->trip->slug)->json('data.departures'))->keyBy('start');
        $this->assertSame('2026-12-12', $api['2026-12-01']['end']);
        $this->assertSame('2026-12-31', $api['2026-12-20']['end']);
    }

    public function test_saving_twice_changes_nothing_and_never_duplicates_a_date(): void
    {
        Carbon::setTestNow('2026-11-10 06:00:00');
        $dates = ['2026-12-01', '2026-12-02', '2026-12-03'];
        foreach ([1, 2, 3] as $_) {
            Livewire::test(EditTrip::class, ['record' => $this->trip->id])->set('data.departure_dates', $dates)->call('save')->assertHasNoFormErrors();
        }
        $this->assertSame($dates, $this->dbDates());
        $this->assertSame(3, Departure::withTrashed()->where('trip_id', $this->trip->id)->count());
    }

    public function test_removing_and_adding_a_date_back_restores_it_instead_of_duplicating(): void
    {
        Carbon::setTestNow('2026-11-10 06:00:00');
        DepartureSync::apply($this->trip, ['2026-12-01', '2026-12-02']);
        DepartureSync::apply($this->trip, ['2026-12-02']);
        $this->assertSame(['2026-12-02'], $this->dbDates());
        DepartureSync::apply($this->trip, ['2026-12-01', '2026-12-02']);

        $this->assertSame(['2026-12-01', '2026-12-02'], $this->dbDates());
        $this->assertSame(['2026-12-01', '2026-12-02'], $this->apiDates());
        $this->assertSame(2, Departure::withTrashed()->where('trip_id', $this->trip->id)->count());
    }

    public function test_a_departure_with_bookings_can_still_be_removed_and_the_booking_keeps_its_details(): void
    {
        Carbon::setTestNow('2026-11-10 06:00:00');
        DepartureSync::apply($this->trip, ['2026-12-01', '2026-12-02']);
        $dep = $this->trip->departures()->whereDate('start_date', '2026-12-01')->first();
        $dep->update(['seats_booked' => 3]);
        $booking = \App\Models\Booking::create([
            'reference' => 'ATH-TEST01', 'trip_id' => $this->trip->id, 'departure_id' => $dep->id, 'provider' => 'hbl', 'pax' => 3, 'lead_name' => 'Anna Keller', 'lead_email' => 'anna@example.com',
            'total_cents' => 450000, 'deposit_cents' => 90000, 'snapshot' => ['trip' => 'Test', 'start' => '2026-12-01', 'end' => '2026-12-14'],
        ]);

        $r = DepartureSync::apply($this->trip, ['2026-12-02']);

        $this->assertSame(['2026-12-02'], $r['dates']);
        $this->assertSame(1, $r['removed']);
        $this->assertSame(1, $r['with_bookings']);
        $this->assertSame(['2026-12-02'], $this->apiDates());
        // the booking is untouched and can still say which departure it was for
        $booking->refresh();
        $this->assertNotNull($booking->departure_id);
        $this->assertSame('2026-12-01', $booking->departure->start_date->toDateString());
        $this->assertSame('2026-12-01', $booking->snapshot['start']);
    }

    public function test_every_kind_of_departure_that_is_listed_on_the_website_is_also_in_the_admin(): void
    {
        Carbon::setTestNow('2026-11-10 06:00:00');
        // a private-kind row (created in the old Departures screen) used to appear on the website's group list but never in the calendar
        $this->trip->departures()->create(['start_date' => '2026-12-05', 'end_date' => '2026-12-13', 'capacity' => 4, 'status' => 'available', 'kind' => 'private']);
        $this->trip->departures()->create(['start_date' => '2026-12-06', 'end_date' => '2026-12-14', 'capacity' => 14, 'status' => 'available', 'kind' => 'group']);

        $this->assertSame(['2026-12-06'], $this->apiDates());
        $this->assertSame($this->apiDates(), $this->adminDates());
    }

    public function test_hundreds_of_dates_round_trip_exactly(): void
    {
        Carbon::setTestNow('2026-11-10 06:00:00');
        $dates = [];
        for ($d = Carbon::parse('2026-11-10'); count($dates) < 600; $d->addDay()) {
            $dates[] = $d->toDateString();
        }
        Livewire::test(EditTrip::class, ['record' => $this->trip->id])->set('data.departure_dates', $dates)->call('save')->assertHasNoFormErrors();

        $this->assertSame($dates, $this->dbDates());
        $this->assertSame($dates, $this->apiDates());
        $this->assertSame($dates, $this->adminDates());
    }
}
