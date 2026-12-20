<?php

namespace Tests\Feature;

use App\Filament\Resources\Trips\Pages\CreateTrip;
use App\Filament\Resources\Trips\Pages\EditTrip;
use App\Filament\Resources\Trips\Pages\ListTrips;
use App\Filament\Resources\Trips\RelationManagers\ItineraryDaysRelationManager;
use App\Models\Departure;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\TestDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TripAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ReferenceDataSeeder::class, TestDataSeeder::class]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
    }

    public function test_seed_data_has_expected_shape(): void
    {
        $this->assertSame(1522, Departure::count());
        $this->assertSame(4, \App\Models\Destination::count());
    }

    public function test_provider_is_per_trip_and_deposit_rules(): void
    {
        $ebc = Trip::where('slug', 'everest-base-camp-trek')->first();
        $abc = Trip::where('slug', 'annapurna-base-camp-trek')->first();

        $this->assertSame('hbl', $ebc->providerFor($ebc->departures()->first()));
        $this->assertSame('wetravel', $abc->providerFor());
        $this->assertSame(20.0, $ebc->depositPercent());
        $this->assertSame(30.0, Trip::where('slug', 'druk-path-trek')->first()->depositPercent());
    }

    public function test_screens_render(): void
    {
        $trip = Trip::where('slug', 'everest-base-camp-trek')->first();
        Livewire::test(ListTrips::class)->assertSuccessful()->assertCanSeeTableRecords(Trip::all());
        Livewire::test(CreateTrip::class)->assertSuccessful();
        Livewire::test(EditTrip::class, ['record' => $trip->id])->assertSuccessful();
        Livewire::test(\App\Filament\Resources\Destinations\Pages\ListDestinations::class)->assertSuccessful();
        Livewire::test(\App\Filament\Resources\Activities\Pages\ListActivities::class)->assertSuccessful();
        Livewire::test(\App\Filament\Resources\Destinations\Pages\CreateDestination::class)->assertSuccessful();
        Livewire::test(\App\Filament\Resources\Activities\Pages\CreateActivity::class)->assertSuccessful();
        foreach ([ItineraryDaysRelationManager::class] as $rm) {
            Livewire::test($rm, ['ownerRecord' => $trip, 'pageClass' => EditTrip::class])->assertSuccessful();
        }
    }

    public function test_create_trip_and_pick_departure_start_dates_in_the_calendar(): void
    {
        $dest = \App\Models\Destination::where('slug', 'nepal')->first();
        Livewire::test(CreateTrip::class)->fillForm([
            'title' => 'Test Trek', 'slug' => 'test-trek', 'destination_id' => $dest->id,
            'duration_days' => 5, 'booking_provider' => 'hbl', 'status' => 'draft',
        ])->call('create')->assertHasNoFormErrors();

        $trip = Trip::where('slug', 'test-trek')->first();
        $this->assertNotNull($trip);
        $this->assertTrue($trip->group_departures);

        // only start dates are chosen; the end date is start + days - 1
        Livewire::test(EditTrip::class, ['record' => $trip->id])
            ->fillForm(['departure_dates' => ['2027-03-01', '2027-03-03', '2027-03-05']])->call('save')->assertHasNoFormErrors();
        $this->assertSame(3, $trip->departures()->count());
        $last = $trip->departures()->reorder('start_date', 'desc')->first();   // the relation is already ordered by start date
        $this->assertSame('2027-03-09', $last->end_date->toDateString());
        $this->assertSame(0, $last->capacity);   // a new date has no seat limit

        // a date that is taken out of the calendar is removed, even when it already has bookings
        $trip->departures()->whereDate('start_date', '2027-03-03')->update(['seats_booked' => 2]);
        Livewire::test(EditTrip::class, ['record' => $trip->id])
            ->fillForm(['departure_dates' => ['2027-03-01']])->call('save')->assertHasNoFormErrors();
        $this->assertSame(['2027-03-01'], $trip->departures()->orderBy('start_date')->get()->map(fn ($d) => $d->start_date->toDateString())->all());

        // the trip length changing moves the end dates
        $trip->update(['duration_days' => 7]);
        \App\Support\DepartureSync::apply($trip->fresh(), ['2027-03-01', '2027-03-03']);
        $this->assertSame('2027-03-07', $trip->departures()->whereDate('start_date', '2027-03-01')->first()->end_date->toDateString());
    }

    public function test_the_minimum_number_of_participants_is_saved_from_the_departures_tab(): void
    {
        $trip = Trip::firstOrFail();
        Livewire::test(EditTrip::class, ['record' => $trip->id])->assertFormSet(['min_participants' => 1])
            ->fillForm(['min_participants' => 0])->call('save')->assertHasFormErrors(['min_participants'])
            ->fillForm(['min_participants' => 4])->call('save')->assertHasNoFormErrors();
        $this->assertSame(4, $trip->fresh()->minParticipants());
    }

    public function test_group_departures_can_be_switched_off_for_a_trip(): void
    {
        $trip = Trip::where('slug', 'everest-base-camp-trek')->first();
        $this->assertNotEmpty($this->getJson('/api/trips/'.$trip->slug)->json('data.departures'));

        Livewire::test(EditTrip::class, ['record' => $trip->id])->fillForm(['group_departures' => false])->call('save')->assertHasNoFormErrors();
        $d = $this->getJson('/api/trips/'.$trip->slug)->json('data');
        $this->assertFalse($d['group']['enabled']);
        $this->assertSame([], $d['departures']);
    }

    public function test_trip_content_tabs_save(): void
    {
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        Livewire::test(EditTrip::class, ['record' => $trip->id])->fillForm([
            'summary' => 'Lead sentence.',
            'highlights' => '<ul><li>First highlight</li><li>Second highlight</li></ul>',
            'highlights_title' => 'Why go', 'overview_title' => 'About the trek',
            'inclusion_groups' => [['name' => 'Guide and Staff', 'icon' => 'guide', 'items' => '<ul><li>Guide</li></ul>']],
            'exclusions_title' => 'Not included', 'exclusions' => '<ul><li>Flights</li></ul>',
            'elevation_profile' => [['label' => 'Lukla', 'altitude_m' => 2840]],
            'priceTiers' => [['min_pax' => 1, 'max_pax' => null, 'price_cents' => 990]],
            'video_url' => 'https://www.youtube.com/watch?v=abc',
        ])->call('save')->assertHasNoFormErrors();

        $trip->refresh();
        $this->assertStringContainsString('Second highlight', $trip->highlights);
        $this->assertSame('Why go', $this->getJson('/api/trips/'.$trip->slug)->json('data.highlights.title'));
        $this->assertSame('About the trek', $this->getJson('/api/trips/'.$trip->slug)->json('data.overview_title'));
        $this->assertSame('guide', $this->getJson('/api/trips/'.$trip->slug)->json('data.inclusions.groups.0.icon'));
        $this->assertStringContainsString('Flights', $trip->exclusions);
        $this->assertSame(2840, $trip->elevation_profile[0]['altitude_m']);
        $this->assertSame(99000, $trip->priceTiers()->whereNull('departure_id')->orderBy('min_pax')->first()->price_cents);
    }

    public function test_long_lists_are_edited_in_their_own_tables(): void
    {
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        $ctx = ['ownerRecord' => $trip, 'pageClass' => EditTrip::class];

        Livewire::test(ItineraryDaysRelationManager::class, $ctx)
            ->callTableAction('create', data: ['day_no' => 1, 'title' => 'Arrival', 'summary' => 'Short', 'body' => '<p>Long</p>'])->assertHasNoTableActionErrors();


        $this->assertSame([1, 1, 1, 1], [$trip->itineraryDays()->count(), 1, 1, 1]);
    }

    public function test_a_day_has_a_driving_distance_shown_in_km_and_miles(): void
    {
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        Livewire::test(ItineraryDaysRelationManager::class, ['ownerRecord' => $trip, 'pageClass' => EditTrip::class])
            ->callTableAction('create', data: ['day_no' => 1, 'title' => 'Drive to Syabrubesi', 'summary' => 'Short', 'body' => '<p>Long</p>', 'distance_km' => 8, 'driving_distance_km' => 120])
            ->assertHasNoTableActionErrors();

        $stats = $this->getJson('/api/trips/'.$trip->slug)->json('data.itinerary.0.stats');
        $this->assertSame('120 km / 74.56 mi', $stats['driving_distance']);
        $this->assertSame('8 km / 4.97 mi', $stats['distance']);   // the trekking distance is as before

        $trip->itineraryDays()->update(['driving_distance_km' => null]);
        $this->assertNull($this->getJson('/api/trips/'.$trip->slug)->json('data.itinerary.0.stats.driving_distance'));   // none entered: no line

        $trip->itineraryDays()->update(['driving_distance_km' => 7.5]);
        $html = \App\Support\TripPdf::html($this->getJson('/api/trips/'.$trip->slug)->json('data'));
        $this->assertStringContainsString('Driving distance:</b> 7.5 km / 4.66 mi', $html);   // and in the PDF
    }

    public function test_the_four_meal_options_of_a_day_are_on_one_line(): void
    {
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        $t = Livewire::test(ItineraryDaysRelationManager::class, ['ownerRecord' => $trip, 'pageClass' => EditTrip::class])->mountTableAction('create');
        $field = collect($t->instance()->getMountedTableActionForm()->getFlatComponents())->first(fn ($c) => $c instanceof \Filament\Forms\Components\CheckboxList && $c->getName() === 'meal_options');

        $this->assertSame(4, $field->getColumns()['default'] ?? $field->getColumns()['lg'] ?? 0);   // four columns: Breakfast, Lunch, Dinner, Farewell Dinner side by side
        $this->assertSame('full', $field->getColumnSpan()['default'] ?? null);                       // across the whole form, so they have room for one line
    }

    public function test_the_tripadvisor_line_can_be_switched_off_per_trip(): void
    {
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        $this->assertTrue($this->getJson('/api/trips/'.$trip->slug)->json('data.rating.show'));   // on by default
        \App\Models\Setting::updateOrCreate(['key' => 'google_review_count'], ['value' => 847]);
        $this->assertEquals(847, $this->getJson('/api/trips/'.$trip->slug)->json('data.rating.google_count'));

        Livewire::test(EditTrip::class, ['record' => $trip->id])
            ->assertFormSet(['show_tripadvisor' => true]);

        Livewire::test(EditTrip::class, ['record' => $trip->id])->fillForm(['show_tripadvisor' => false])->call('save')->assertHasNoFormErrors();
        $this->assertFalse($this->getJson('/api/trips/'.$trip->slug)->json('data.rating.show'));
        $this->assertTrue(Trip::where('slug', 'everest-base-camp-trek')->first()->show_tripadvisor);   // other trips are untouched
    }

    public function test_notes_are_written_in_site_settings_and_ticked_per_trip(): void
    {
        \App\Models\Setting::updateOrCreate(['key' => 'site_notes'], ['value' => [
            ['id' => 'general', 'title' => 'Note', 'style' => 'warn', 'icon' => 'info', 'full' => false, 'text' => '<p>General words.</p>'],
            ['id' => 'lukla', 'title' => 'Lukla flight information', 'style' => 'info', 'icon' => 'plane', 'full' => false, 'text' => '<p>Lukla words.</p>'],
        ]]);
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();

        Livewire::test(EditTrip::class, ['record' => $trip->id])->fillForm(['itinerary_notes' => ['lukla']])->call('save')->assertHasNoFormErrors();
        $notes = $this->getJson('/api/trips/'.$trip->slug)->json('data.itinerary_notes');
        $this->assertSame(['lukla'], array_column($notes, 'key'));
        $this->assertSame('Lukla flight information', $notes[0]['title']);

        Livewire::test(EditTrip::class, ['record' => $trip->id])->fillForm(['itinerary_notes' => []])->call('save');
        $this->assertSame([], $this->getJson('/api/trips/'.$trip->slug)->json('data.itinerary_notes'));
    }

    public function test_a_note_marker_inside_any_text_is_replaced_by_the_note(): void
    {
        \App\Models\Setting::updateOrCreate(['key' => 'site_notes'], ['value' => [
            ['id' => 'heli', 'title' => 'Helicopter Option', 'style' => 'info', 'icon' => 'heli', 'full' => true, 'text' => '<p>Heli words.</p>'],
        ]]);
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        $trip->update(['summary' => '<p>Intro</p><p>{{note:heli}}</p><p>{{note:missing}}</p>']);

        $lead = $this->getJson('/api/trips/'.$trip->slug)->json('data.lead');
        $this->assertStringContainsString('<b>', $lead);
        $this->assertStringContainsString('Helicopter Option', $lead);
        $this->assertStringContainsString('Heli words.', $lead);
        $this->assertStringNotContainsString('{{', $lead);

        // texts inside lists (itinerary days) are reached too
        $trip->itineraryDays()->create(['day_no' => 1, 'title' => 'Arrival', 'body' => '<p>Day text</p><p>{{note:heli}}</p>']);
        $this->assertStringContainsString('Heli words.', json_encode($this->getJson('/api/trips/'.$trip->slug)->json('data.itinerary.0')));

        // edit the note once: the text changes everywhere
        \App\Models\Setting::updateOrCreate(['key' => 'site_notes'], ['value' => [
            ['id' => 'heli', 'title' => 'Helicopter Option', 'style' => 'info', 'icon' => 'heli', 'full' => true, 'text' => '<p>New words.</p>'],
        ]]);
        $this->assertStringContainsString('New words.', $this->getJson('/api/trips/'.$trip->slug)->json('data.lead'));
    }

    public function test_a_pasted_notice_with_the_title_of_a_site_note_is_shown_as_that_note_on_every_day(): void
    {
        \App\Models\Setting::updateOrCreate(['key' => 'site_notes'], ['value' => [
            ['id' => 'heli', 'title' => 'Helicopter Option', 'style' => 'info', 'icon' => 'heli', 'full' => true, 'text' => '<p>Heli words.</p>'],
        ]]);
        \App\Support\TripImport\NoteMarkers::reset();
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        $trip->itineraryDays()->create(['day_no' => 2, 'title' => 'Fly', 'body' => '<p>Day text</p><p>{{note:heli}}</p>']);
        $trip->itineraryDays()->create(['day_no' => 13, 'title' => 'Return', 'body' => '<p>Back</p><blockquote><p><strong>Helicopter Option</strong></p><p>Old pasted words.</p></blockquote><blockquote><p><strong>Something else</strong></p><p>Stays a quote.</p></blockquote>']);

        $days = $this->getJson('/api/trips/'.$trip->slug)->json('data.itinerary');
        $box = fn ($d) => str_contains($d['body'], 'tp-nb') && str_contains($d['body'], 'Heli words.');
        $this->assertTrue($box($days[0]));
        $this->assertTrue($box($days[1]));   // day 13 looks like day 2
        $this->assertStringNotContainsString('Old pasted words.', $days[1]['body']);
        $this->assertStringContainsString('Stays a quote.', $days[1]['body']);   // a notice that is not a site note is left alone
    }

    public function test_a_trip_can_have_its_own_notes_and_site_notes_use_their_titles(): void
    {
        \App\Models\Setting::updateOrCreate(['key' => 'site_notes'], ['value' => [
            ['id' => 'general', 'title' => 'Please read', 'style' => 'warn', 'icon' => 'info', 'full' => false, 'text' => '<p>General words.</p>'],
        ]]);
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();

        Livewire::test(EditTrip::class, ['record' => $trip->id])
            ->fillForm(['itinerary_notes' => ['general'], 'custom_notes' => [['title' => 'Snow season', 'text' => '<p>Bring spikes.</p>']]])
            ->call('save')->assertHasNoFormErrors();

        $notes = $this->getJson('/api/trips/'.$trip->slug)->json('data.itinerary_notes');
        $this->assertSame(['Snow season', 'Please read'], array_column($notes, 'title'));   // the trip's own notes come first
        $this->assertSame('<p>Bring spikes.</p>', $notes[0]['html']);
    }

    public function test_calendar_changes_are_only_saved_when_save_is_pressed(): void
    {
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();   // 9 days, no departures yet
        $this->assertSame(0, $trip->departures()->count());

        $page = Livewire::test(EditTrip::class, ['record' => $trip->id])->set('data.departure_dates', ['2027-04-01', '2027-04-02']);
        $this->assertSame(0, $trip->departures()->count());   // picking dates saves nothing

        $page->call('save')->assertHasNoFormErrors();
        $this->assertSame(2, $trip->departures()->count());
        $this->assertSame('2027-04-09', $trip->departures()->whereDate('start_date', '2027-04-01')->first()->end_date->toDateString());

        $page->set('data.departure_dates', ['2027-04-02']);
        $this->assertSame(2, $trip->departures()->count());   // unpicking saves nothing either
        $page->call('save');
        $this->assertSame(['2027-04-02'], $trip->departures()->get()->map(fn ($d) => $d->start_date->toDateString())->all());
    }

    public function test_one_price_can_be_the_display_price_and_it_sets_the_from_price(): void
    {
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        $rows = [
            ['min_pax' => 1, 'max_pax' => 1, 'price_cents' => 1300, 'is_display' => false],
            ['min_pax' => 2, 'max_pax' => 5, 'price_cents' => 1100, 'is_display' => false],
            ['min_pax' => 6, 'max_pax' => null, 'price_cents' => 900, 'is_display' => true],
        ];
        Livewire::test(EditTrip::class, ['record' => $trip->id])->fillForm(['priceTiers' => $rows])->call('save')->assertHasNoFormErrors();
        $this->assertSame(900, $this->getJson('/api/trips/'.$trip->slug)->json('data.price.from'));   // the displayed price, not the 2-person one

    }

    public function test_each_departure_can_be_edited_in_the_list_and_is_saved_with_the_trip(): void
    {
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        $page = Livewire::test(EditTrip::class, ['record' => $trip->id])
            ->set('data.departure_dates', ['2027-05-01', '2027-05-02'])
            ->set('data.departure_edits', ['2027-05-02' => ['capacity' => 10, 'status' => 'limited', 'price' => 1450]]);
        $this->assertSame(0, $trip->departures()->count());   // nothing saved yet

        $page->call('save')->assertHasNoFormErrors();
        $d = $trip->departures()->whereDate('start_date', '2027-05-02')->first();
        $this->assertSame([10, 'limited', 145000], [$d->capacity, $d->status, $d->price_override_cents]);
        $this->assertSame([0, 'available', null], [($o = $trip->departures()->whereDate('start_date', '2027-05-01')->first())->capacity, $o->status, $o->price_override_cents]);

        // edit a saved one later; a price cleared goes back to the trip price; seats never go below the booked seats
        $o->update(['seats_booked' => 5]);
        $page = Livewire::test(EditTrip::class, ['record' => $trip->id])
            ->set('data.departure_dates', ['2027-05-01', '2027-05-02'])
            ->set('data.departure_edits', ['2027-05-01' => ['capacity' => 3, 'status' => 'sold_out'], '2027-05-02' => ['price' => null]]);
        $page->call('save');
        $this->assertSame([5, 'sold_out'], [$o->fresh()->capacity, $o->fresh()->status]);
        $this->assertNull($d->fresh()->price_override_cents);
    }

    public function test_packing_list_is_categories_that_each_repeat_name_quantity_and_description(): void
    {
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        Livewire::test(EditTrip::class, ['record' => $trip->id])->fillForm([
            'packing_intro' => '<p>Pack light.</p>',
            'packingGroups' => [
                ['category' => 'Footwear', 'items' => [
                    ['text' => 'Hiking socks', 'quantity' => '4 pairs', 'description' => '<p>Dry feet.</p>'],
                    ['text' => 'Boots', 'quantity' => '1 pair', 'description' => null],
                ]],
                ['category' => 'General (Essential Gear)', 'items' => [['text' => 'Daypack', 'quantity' => '1', 'description' => null]]],
            ],
        ])->call('save')->assertHasNoFormErrors();

        $p = $this->getJson('/api/trips/'.$trip->slug)->json('data.packing');
        $this->assertSame('<p>Pack light.</p>', $p['intro']);
        $this->assertSame(['Footwear', 'General (Essential Gear)'], array_column($p['groups'], 'name'));
        $this->assertSame(['Hiking socks', 'Boots'], array_column($p['groups'][0]['items'], 'text'));
        $this->assertSame(['text' => 'Hiking socks', 'quantity' => '4 pairs', 'description' => '<p>Dry feet.</p>'], $p['groups'][0]['items'][0]);
        $this->assertNull($p['groups'][0]['note']);   // no note: nothing is shown

        // it loads back as the same categories and items, ready to edit
        Livewire::test(EditTrip::class, ['record' => $trip->id])->assertFormSet(fn ($state) => collect($state['packingGroups'])->map(fn ($g) => [$g['category'], count($g['items'])])->values()->all() === [['Footwear', 2], ['General (Essential Gear)', 1]]);

        // removing a category removes its items
        Livewire::test(EditTrip::class, ['record' => $trip->id])->fillForm(['packingGroups' => [['category' => 'General (Essential Gear)', 'items' => [['text' => 'Daypack', 'quantity' => '1', 'description' => null]]]]])->call('save');
        $this->assertSame(1, $trip->packingItems()->count());
    }

    public function test_departure_statuses_have_icons_text_and_an_optional_custom_text(): void
    {
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        Livewire::test(EditTrip::class, ['record' => $trip->id])
            ->set('data.departure_dates', ['2027-06-01', '2027-06-02', '2027-06-03', '2027-06-04'])
            ->set('data.departure_edits', [
                '2027-06-02' => ['status' => 'limited', 'capacity' => 14],
                '2027-06-03' => ['status' => 'selling_fast', 'note' => 'Only 3 places left at this price'],
                '2027-06-04' => ['status' => 'sold_out'],
            ])->call('save')->assertHasNoFormErrors();
        $trip->departures()->whereDate('start_date', '2027-06-02')->update(['seats_booked' => 10]);

        $d = collect($this->getJson('/api/trips/'.$trip->slug)->json('data.departures'))->keyBy('start');
        $this->assertSame(['available', null], [$d['2027-06-01']['status'], $d['2027-06-01']['status_text']]);
        $this->assertSame(['limited', 'Only 4 spaces left'], [$d['2027-06-02']['status'], $d['2027-06-02']['status_text']]);   // worked out from the seats
        $this->assertSame(['selling_fast', 'Only 3 places left at this price'], [$d['2027-06-03']['status'], $d['2027-06-03']['status_text']]);
        $this->assertSame('sold_out', $d['2027-06-04']['status']);                                                                 // still listed, greyed out
    }

    public function test_departure_cards_show_the_one_person_price_not_the_display_price(): void
    {
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        Livewire::test(EditTrip::class, ['record' => $trip->id])->fillForm(['priceTiers' => [
            ['min_pax' => 1, 'max_pax' => 1, 'price_cents' => 1300, 'is_display' => false],
            ['min_pax' => 2, 'max_pax' => 4, 'price_cents' => 1100, 'is_display' => true],
            ['min_pax' => 5, 'max_pax' => null, 'price_cents' => 900, 'is_display' => false],
        ]])->call('save')->assertHasNoFormErrors();
        $trip->departures()->create(['start_date' => '2027-07-01', 'end_date' => '2027-07-09', 'capacity' => 14, 'status' => 'available', 'kind' => 'group']);
        $trip->departures()->create(['start_date' => '2027-07-02', 'end_date' => '2027-07-10', 'capacity' => 14, 'status' => 'available', 'kind' => 'group', 'price_override_cents' => 120000]);

        $data = $this->getJson('/api/trips/'.$trip->slug)->json('data');
        $this->assertSame(1100, $data['price']['from']);                                        // the price card: the display price
        $d = collect($data['departures'])->keyBy('start');
        $this->assertSame(1300, $d['2027-07-01']['price']);                                       // departure cards: 1 person
        $this->assertSame(1200, $d['2027-07-02']['price']);                                       // a price set on that date still wins
    }

    public function test_elevation_points_are_generated_from_the_itinerary_altitudes(): void
    {
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        $trip->itineraryDays()->create(['day_no' => 1, 'title' => 'Drive', 'altitudes' => [['place' => 'Kathmandu', 'altitude_m' => 1400]], 'sort' => 0]);
        $trip->itineraryDays()->create(['day_no' => 2, 'title' => 'Trek', 'altitudes' => [['place' => 'Lama Hotel', 'altitude_m' => 2470], ['place' => 'Rimche', 'altitude_m' => 2400], ['place' => '', 'altitude_m' => null]], 'sort' => 1]);
        $trip->itineraryDays()->create(['day_no' => 3, 'title' => 'Rest', 'altitudes' => [], 'sort' => 2]);

        $this->assertSame([
            ['day' => 'Day 1', 'label' => 'Kathmandu', 'altitude_m' => 1400],
            ['day' => 'Day 2', 'label' => 'Lama Hotel', 'altitude_m' => 2470],
            ['day' => 'Day 2', 'label' => 'Rimche', 'altitude_m' => 2400],
        ], \App\Support\ElevationProfile::fromItinerary($trip));
    }

    public function test_the_trip_map_is_added_once_and_can_be_downloaded(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Storage::disk('public')->put('maps/route.png', 'png-bytes');
        $map = \Awcodes\Curator\Models\Media::create(['disk' => 'public', 'path' => 'maps/route.png', 'name' => 'route', 'ext' => 'png', 'type' => 'image/png', 'visibility' => 'public']);
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        $trip->update(['map_image_id' => $map->id]);

        $data = $this->getJson('/api/trips/'.$trip->slug)->json('data.map');
        $this->assertNotNull($data['image']);
        $this->assertStringEndsWith('/api/trips/langtang-valley-trek/map-download', $data['file']);   // the same map, as a download

        $this->get('/api/trips/langtang-valley-trek/map-download')->assertOk()->assertHeader('content-disposition', 'attachment; filename=langtang-valley-trek-map.png');
        $trip->update(['map_image_id' => null]);
        $this->get('/api/trips/langtang-valley-trek/map-download')->assertNotFound();
    }

    public function test_faqs_are_groups_that_each_repeat_question_and_answer(): void
    {
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        Livewire::test(EditTrip::class, ['record' => $trip->id])->fillForm(['faqGroups' => [
            ['group' => 'Trek Cost', 'items' => [['question' => 'What is included?', 'answer' => '<p>Permits and guides.</p>'], ['question' => 'Any hidden costs?', 'answer' => '<p>No.</p>']]],
            ['group' => 'General', 'items' => [['question' => 'Best season?', 'answer' => '<p>Spring and autumn.</p>']]],
        ]])->call('save')->assertHasNoFormErrors();

        $f = $this->getJson('/api/trips/'.$trip->slug)->json('data.faqs');
        $this->assertSame(['Trek Cost', 'General'], array_column($f, 'name'));
        $this->assertSame(['What is included?', 'Any hidden costs?'], array_column($f[0]['items'], 'question'));

        Livewire::test(EditTrip::class, ['record' => $trip->id])->assertFormSet(fn ($state) => collect($state['faqGroups'])->map(fn ($g) => [$g['group'], count($g['items'])])->values()->all() === [['Trek Cost', 2], ['General', 1]]);
        Livewire::test(EditTrip::class, ['record' => $trip->id])->fillForm(['faqGroups' => [['group' => 'General', 'items' => [['question' => 'Best season?', 'answer' => '<p>Spring.</p>']]]]])->call('save');
        $this->assertSame(1, $trip->faqs()->count());
    }

    public function test_good_to_know_is_one_tab_with_an_intro_and_a_repeater_of_topics(): void
    {
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        $this->assertSame('Good to know', $this->getJson('/api/trips/'.$trip->slug)->json('data.good_to_know.title'));   // the default
        Livewire::test(EditTrip::class, ['record' => $trip->id])->assertFormSet(['good_to_know_title' => 'Good to know']);
        Livewire::test(EditTrip::class, ['record' => $trip->id])->fillForm(['good_to_know_title' => 'Before you go'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Before you go', $this->getJson('/api/trips/'.$trip->slug)->json('data.good_to_know.title'));
        Livewire::test(EditTrip::class, ['record' => $trip->id])->fillForm(['good_to_know_title' => ''])->call('save');
        $this->assertSame('Good to know', $this->getJson('/api/trips/'.$trip->slug)->json('data.good_to_know.title'));   // empty = the default
        Livewire::test(EditTrip::class, ['record' => $trip->id])->fillForm([
            'good_to_know_intro' => '<p>Read before you book.</p>',
            'goodItems' => [['title' => 'How high?', 'body' => '<p>5,364 m</p>'], ['title' => 'Insurance', 'body' => '<p>Required.</p>']],
        ])->call('save')->assertHasNoFormErrors();

        $g = $this->getJson('/api/trips/'.$trip->slug)->json('data.good_to_know');
        $this->assertSame('<p>Read before you book.</p>', $g['intro']);
        $this->assertSame(['How high?', 'Insurance'], array_column($g['items'], 'title'));

        Livewire::test(EditTrip::class, ['record' => $trip->id])->assertFormSet(fn ($state) => collect($state['goodItems'])->pluck('title')->all() === ['How high?', 'Insurance']);
        Livewire::test(EditTrip::class, ['record' => $trip->id])->fillForm(['goodItems' => [['title' => 'Insurance', 'body' => '<p>Required.</p>']]])->call('save');
        $this->assertSame(1, $trip->notices()->count());
    }

    public function test_rich_text_inside_nested_repeaters_can_be_edited_without_hitting_the_livewire_depth_limit(): void
    {
        // Livewire's default limit of 10 levels broke editing rich text inside a repeater (the report was an FAQ answer,
        // data.faqGroups.0.items.1.answer.content.0.content.0.content.0). FAQ answers are edited in a pop-up now, but
        // rich text still sits in repeater rows elsewhere, such as the inclusion groups.
        $this->assertGreaterThanOrEqual(40, config('livewire.payload.max_nesting_depth'));
        $this->assertGreaterThanOrEqual(4 * 1024 * 1024, config('livewire.payload.max_size'));

        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        $trip->update(['inclusion_groups' => [['name' => 'Guide', 'icon' => 'guide', 'items' => '<ul><li><p>First</p></li></ul>']]]);

        $page = Livewire::test(EditTrip::class, ['record' => $trip->id]);
        $group = array_key_first($page->get('data.inclusion_groups'));
        // the browser holds the text as editor JSON (document > list > item > paragraph > text)
        $page->set("data.inclusion_groups.{$group}.items", ['type' => 'doc', 'content' => [['type' => 'bulletList', 'content' => [['type' => 'listItem', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'First']]]]]]]]]);
        $page->set("data.inclusion_groups.{$group}.items.content.0.content.0.content.0.content.0.text", 'Edited')->call('save')->assertHasNoFormErrors();   // 12 levels deep

        $this->assertStringContainsString('Edited', $trip->fresh()->inclusion_groups[0]['items']);
    }

    public function test_the_old_livewire_limit_of_ten_levels_is_what_broke_the_nested_editor(): void
    {
        // documents the original error: with Livewire's default limit the same kind of edit throws
        config(['livewire.payload.max_nesting_depth' => 10]);
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        $trip->update(['inclusion_groups' => [['name' => 'Guide', 'icon' => 'guide', 'items' => '<p>First</p>']]]);

        $page = Livewire::test(EditTrip::class, ['record' => $trip->id]);
        $group = array_key_first($page->get('data.inclusion_groups'));
        $page->set("data.inclusion_groups.{$group}.items", ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'First']]]]]);

        $this->expectException(\Livewire\Exceptions\MaxNestingDepthExceededException::class);
        $page->set("data.inclusion_groups.{$group}.items.content.0.content.0.text", 'Edited');
        $page->set("data.inclusion_groups.{$group}.items.content.0.content.0.marks.0.type", 'bold');   // one level deeper than the default allows
    }
    public function test_saving_a_trip_refreshes_that_trip_on_the_website_once(): void
    {
        config(['services.frontend.revalidate_secret' => 'secret', 'services.frontend.url' => 'http://site.test']);
        \Illuminate\Support\Facades\Http::fake();
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();

        // a provider change plus several related rows in one save = one request to the website
        $trip->update(['booking_provider' => 'hbl']);
        $trip->faqs()->create(['group_name' => 'General', 'question' => 'Q?', 'answer' => '<p>A</p>', 'sort' => 0]);
        $trip->packingItems()->create(['category' => 'Feet', 'text' => 'Socks', 'sort' => 0]);
        $trip->departures()->create(['start_date' => '2027-08-01', 'end_date' => '2027-08-09', 'capacity' => 14, 'status' => 'available', 'kind' => 'group']);
        \App\Support\FrontendCache::flush();

        \Illuminate\Support\Facades\Http::assertSentCount(1);
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => $r->url() === 'http://site.test/api/revalidate/'
            && $r->hasHeader('x-revalidate-secret', 'secret') && $r['tags'] === ['trip-langtang-valley-trek', 'page-find-trips', 'pages', 'sitemap']);   // the Find trips page lists every trip; the sitemaps list every address
    }

    public function test_nothing_is_sent_to_the_website_when_it_is_not_configured(): void
    {
        config(['services.frontend.revalidate_secret' => null]);
        \Illuminate\Support\Facades\Http::fake();
        Trip::where('slug', 'langtang-valley-trek')->first()->update(['booking_provider' => 'hbl']);
        \App\Support\FrontendCache::flush();
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_pressing_save_without_touching_anything_never_loses_faqs_packing_items_or_topics(): void
    {
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        \App\Support\FaqSync::apply($trip, [['group' => 'General', 'items' => [['question' => 'Q1?', 'answer' => '<p>A1</p>'], ['question' => 'Q2?', 'answer' => '<p>A2</p>']]]]);
        \App\Support\PackingSync::apply($trip, [['category' => 'Feet', 'items' => [['text' => 'Socks', 'quantity' => '2 pairs', 'description' => '<p>Warm.</p>']]]]);
        \App\Support\NoticeSync::apply($trip, [['title' => 'How high?', 'body' => '<p>5,364 m</p>'], ['title' => 'Insurance', 'body' => '<p>Required.</p>']]);
        $before = [$trip->faqs()->pluck('id')->all(), $trip->packingItems()->pluck('id')->all(), $trip->notices()->pluck('id')->all()];

        // open the page and press Save, several times, changing only the title
        foreach (['One', 'Two', 'Three'] as $title) {
            Livewire::test(EditTrip::class, ['record' => $trip->id])->fillForm(['title' => "Langtang {$title}"])->call('save')->assertHasNoFormErrors();
        }

        $this->assertSame($before, [$trip->faqs()->pluck('id')->all(), $trip->packingItems()->pluck('id')->all(), $trip->notices()->pluck('id')->all()], 'nothing was deleted or rewritten');
        $this->assertSame('<p>A2</p>', $trip->faqs()->orderBy('sort')->skip(1)->first()->answer);
        $this->assertSame('<p>Required.</p>', $trip->notices()->orderBy('sort')->skip(1)->first()->body);
    }

    public function test_a_failure_while_saving_a_list_never_leaves_it_empty_and_a_big_shrink_is_backed_up(): void
    {
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        \App\Support\FaqSync::apply($trip, [['group' => 'General', 'items' => [['question' => 'Q1?', 'answer' => '<p>A1</p>'], ['question' => 'Q2?', 'answer' => '<p>A2</p>']]]]);

        // the second row cannot be stored (question longer than the column): the whole replacement is rolled back
        try {
            \App\Support\FaqSync::apply($trip, [['group' => 'General', 'items' => [['question' => 'Fine?', 'answer' => '<p>x</p>'], ['question' => str_repeat('x', 600), 'answer' => '<p>y</p>']]]]);
            $this->fail('expected the save to fail');
        } catch (\Throwable $e) {
        }
        $this->assertSame(['Q1?', 'Q2?'], $trip->faqs()->orderBy('sort')->pluck('question')->all(), 'the old list is still there');

        // emptying the list on purpose still works, and the old rows are kept in a backup file
        \Illuminate\Support\Facades\Storage::fake('local');
        \App\Support\FaqSync::apply($trip, []);
        $this->assertSame(0, $trip->faqs()->count());
        $files = \Illuminate\Support\Facades\Storage::disk('local')->files('content-backups');
        $this->assertCount(1, $files);
        $this->assertStringContainsString('Q2?', \Illuminate\Support\Facades\Storage::disk('local')->get($files[0]));
    }

    public function test_the_packing_note_is_saved_with_the_trip_and_reaches_the_website(): void
    {
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        Livewire::test(EditTrip::class, ['record' => $trip->id])
            ->fillForm(['packing_note' => '<ul><li>One duffel bag is provided.</li></ul><p><strong>Note:</strong> Dress modestly.</p>'])
            ->call('save')->assertHasNoFormErrors();

        $this->assertStringContainsString('Dress modestly', $this->getJson('/api/trips/'.$trip->slug)->json('data.packing.note'));
    }

    public function test_the_group_price_toggle_switches_between_the_trip_price_and_the_group_list(): void
    {
        $dest = \App\Models\Destination::where('slug', 'nepal')->first();
        $trip = Trip::create(['title' => 'Price Trek', 'slug' => 'price-trek', 'destination_id' => $dest->id, 'duration_days' => 10, 'wetravel_ref' => '1']);

        $page = Livewire::test(EditTrip::class, ['record' => $trip->id])
            ->assertFormFieldVisible('priceTiers')->assertFormFieldHidden('price_cents')
            ->fillForm(['group_pricing' => false])->assertFormFieldHidden('priceTiers')->assertFormFieldVisible('price_cents');

        // the Trip Price is optional: empty means "Price on request"
        $page->fillForm(['price_cents' => null])->call('save')->assertHasNoFormErrors();
        $this->assertNull($trip->fresh()->price_cents);
        $page->fillForm(['price_cents' => 1450.5])->call('save')->assertHasNoFormErrors();
        $this->assertSame(145050, $trip->fresh()->price_cents);
        $this->assertFalse($trip->fresh()->group_pricing);
    }

    public function test_add_ons_are_picked_on_the_trip_whatever_its_booking_provider(): void
    {
        $dest = \App\Models\Destination::where('slug', 'nepal')->first();
        $trip = Trip::create(['title' => 'Addon Trek', 'slug' => 'addon-trek', 'destination_id' => $dest->id, 'duration_days' => 10, 'booking_provider' => 'wetravel']);
        $a = \App\Models\Addon::create(['name' => 'Extra night', 'price_cents' => 6000, 'pricing_unit' => 'per_person', 'is_active' => true]);
        $b = \App\Models\Addon::create(['name' => 'Porter', 'price_cents' => 24000, 'pricing_unit' => 'per_booking', 'is_active' => true]);

        // visible for every provider (and none), not only HBL
        Livewire::test(EditTrip::class, ['record' => $trip->id])->assertFormFieldVisible('addons')
            ->fillForm(['booking_provider' => 'hbl'])->assertFormFieldVisible('addons')
            ->fillForm(['booking_provider' => null])->assertFormFieldVisible('addons')
            ->fillForm(['booking_provider' => 'hbl', 'addons' => [$a->id]])->call('save')->assertHasNoFormErrors();
        $this->assertSame([$a->id], $trip->fresh()->addons()->pluck('addons.id')->all());

        Livewire::test(EditTrip::class, ['record' => $trip->id])->fillForm(['addons' => [$a->id, $b->id]])->call('save')->assertHasNoFormErrors();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $trip->fresh()->addons()->pluck('addons.id')->all());
        $this->assertSame('Bookings', \App\Filament\Resources\Addons\AddonResource::getNavigationGroup());
    }

    public function test_custom_add_ons_are_written_on_the_trip_with_the_price_in_dollars(): void
    {
        $dest = \App\Models\Destination::where('slug', 'nepal')->first();
        $trip = Trip::create(['title' => 'Custom Addon Trek', 'slug' => 'custom-addon-trek', 'destination_id' => $dest->id, 'duration_days' => 10, 'booking_provider' => 'hbl']);

        Livewire::test(EditTrip::class, ['record' => $trip->id])
            ->fillForm(['customAddons' => [['name' => 'Sherpa porter', 'price_cents' => 240.5, 'max_qty' => 2, 'is_active' => true, 'description' => 'Carries your bag.']]])
            ->call('save')->assertHasNoFormErrors();

        $a = $trip->fresh()->customAddons()->sole();
        $this->assertSame([24050, 2, $trip->id], [$a->price_cents, $a->max_qty, $a->trip_id]);
        $this->assertSame(0, \App\Models\Addon::shared()->count());   // not in the shared Add-ons section
    }

    public function test_the_booking_tab_links_to_the_trip_in_wetravel_when_it_has_a_wetravel_id(): void
    {
        $this->actingAs(\App\Models\User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');
        $trip = Trip::where('slug', 'everest-base-camp-trek')->first() ?? Trip::first();

        $t = Livewire::test(EditTrip::class, ['record' => $trip->id])->fillForm(['booking_provider' => 'wetravel', 'wetravel_ref' => '56844585']);
        $t->assertSeeHtml('https://www.wetravel.com/itinerary_builder/56844585#/builder/trip-basics')->assertSee('Open WeTravel');

        $t->fillForm(['wetravel_ref' => ''])->assertDontSee('Open WeTravel');   // no id: no link
        $t->fillForm(['booking_provider' => 'hbl', 'wetravel_ref' => '56844585'])->assertDontSee('Open WeTravel');   // only for WeTravel trips (the field is hidden)
    }

    public function test_a_packing_category_can_have_a_note_that_is_shown_only_when_its_switch_is_on_and_it_has_text(): void
    {
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        $items = [['text' => 'Boots', 'quantity' => '1 pair', 'description' => null]];
        $save = fn (array $groups) => Livewire::test(EditTrip::class, ['record' => $trip->id])->fillForm(['packingGroups' => $groups])->call('save')->assertHasNoFormErrors();
        $notes = fn () => array_column($this->getJson('/api/trips/'.$trip->slug)->json('data.packing.groups'), 'note', 'name');

        $save([
            ['category' => 'Footwear', 'note_on' => true, 'note' => '<p>Break your boots in first.</p>', 'items' => $items],
            ['category' => 'General (Essential Gear)', 'note_on' => false, 'note' => '<p>Hidden text.</p>', 'items' => $items],   // switch off: not shown, text kept
        ]);
        $this->assertSame(['Footwear' => '<p>Break your boots in first.</p>', 'General (Essential Gear)' => null], $notes());

        // it loads back with the switch and the text, so the editor can carry on
        Livewire::test(EditTrip::class, ['record' => $trip->id])->assertFormSet(fn ($state) => collect($state['packingGroups'])->map(fn ($g) => [$g['category'], $g['note_on'], $g['note']])->values()->all()
            === [['Footwear', true, '<p>Break your boots in first.</p>'], ['General (Essential Gear)', false, '<p>Hidden text.</p>']]);

        // on but empty: nothing is shown
        $save([['category' => 'Footwear', 'note_on' => true, 'note' => '', 'items' => $items], ['category' => 'General (Essential Gear)', 'note_on' => false, 'note' => '<p>Hidden text.</p>', 'items' => $items]]);
        $this->assertSame(['Footwear' => null, 'General (Essential Gear)' => null], $notes());

        // switching it on later shows the text that was kept
        $save([['category' => 'Footwear', 'note_on' => false, 'note' => '', 'items' => $items], ['category' => 'General (Essential Gear)', 'note_on' => true, 'note' => '<p>Hidden text.</p>', 'items' => $items]]);
        $this->assertSame(['Footwear' => null, 'General (Essential Gear)' => '<p>Hidden text.</p>'], $notes());
    }

    public function test_an_emptied_packing_note_or_intro_is_not_sent_so_no_empty_box_is_drawn(): void
    {
        $trip = Trip::where('slug', 'langtang-valley-trek')->first();
        foreach (['<p></p>', '<p><br></p>', '<p>&nbsp;</p>', "<p> \u{00A0} </p>", ''] as $empty) {
            $trip->forceFill(['packing_note' => $empty, 'packing_intro' => $empty])->saveQuietly();
            $p = $this->getJson('/api/trips/'.$trip->slug)->json('data.packing');
            $this->assertNull($p['note'], 'note '.json_encode($empty));
            $this->assertNull($p['intro'], 'intro '.json_encode($empty));
        }
        $trip->forceFill(['packing_note' => '<p>Real text.</p>'])->saveQuietly();
        $this->assertSame('<p>Real text.</p>', $this->getJson('/api/trips/'.$trip->slug)->json('data.packing.note'));
    }
}
