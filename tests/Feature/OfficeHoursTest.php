<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\OfficeHours;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OfficeHoursTest extends TestCase
{
    use RefreshDatabase;

    public function test_summary_groups_days_with_the_same_hours(): void
    {
        $this->assertSame('Sunday to Friday, 10:00 AM to 6:00 PM. Closed on Saturday.', OfficeHours::summary(OfficeHours::week(null)));
        $w = OfficeHours::week(null);
        $w[5]['to'] = '14:00';
        $this->assertSame('Sunday to Thursday, 10:00 AM to 6:00 PM; Friday, 10:00 AM to 2:00 PM. Closed on Saturday.', OfficeHours::summary($w));
    }

    public function test_api_sends_every_day_and_the_summary_line(): void
    {
        $week = OfficeHours::week(null);
        $week[1]['to'] = '17:00:00';   // a time picker saves seconds
        Setting::updateOrCreate(['key' => 'office_hours_week'], ['value' => $week]);
        Setting::updateOrCreate(['key' => 'office_hours'], ['value' => 'Closed on public holidays']);

        $h = $this->getJson('/api/site')->assertOk()->json('data.head_office');
        $this->assertCount(7, $h['hours']);
        $this->assertSame(['day' => 'Monday', 'open' => true, 'from' => '10:00', 'to' => '17:00'], $h['hours'][1]);
        $this->assertFalse($h['hours'][6]['open']);
        $this->assertStringContainsString('Sunday, 10:00 AM to 6:00 PM; Monday, 10:00 AM to 5:00 PM', $h['time']);
        $this->assertStringEndsWith('Closed on public holidays', $h['time']);
        $this->assertSame('Closed on public holidays', $h['note']);
        $this->assertSame(['Sunday', 'Monday', 'Tuesday to Friday', 'Saturday'], array_column($h['hours_groups'], 'days'));

        // a note that repeats the summary is not shown twice
        Setting::updateOrCreate(['key' => 'office_hours'], ['value' => 'Closed on Saturday']);
        Setting::updateOrCreate(['key' => 'office_hours_week'], ['value' => OfficeHours::week(null)]);
        $this->assertSame('Sunday to Friday, 10:00 AM to 6:00 PM. Closed on Saturday.', $this->getJson('/api/site')->json('data.head_office.time'));
    }

    public function test_site_settings_shows_the_week_and_saves_it(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $t = Livewire::test(\App\Filament\Pages\SiteSettings::class)->assertSuccessful()->assertSee('Office hours');
        $this->assertCount(7, $t->get('data.office_hours_week'));
        $first = array_key_first($t->get('data.office_hours_week'));
        $t->set("data.office_hours_week.$first.to", '16:30')->call('save');
        $saved = Setting::where('key', 'office_hours_week')->first()->value;
        $this->assertCount(7, $saved);
        $this->assertSame('Sunday', $saved[0]['day']);
        $this->assertStringStartsWith('16:30', $saved[0]['to']);
    }
}
