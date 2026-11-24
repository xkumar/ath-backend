<?php

namespace Tests\Feature;

use App\Filament\Pages\SiteSettings;
use App\Models\HomepageSection;
use App\Models\Setting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ScheduleCallTest extends TestCase
{
    use RefreshDatabase;

    private function home(): void
    {
        Setting::create(['key' => 'ace_experts', 'value' => [['name' => 'Kathy', 'phone' => '877 306 0650', 'phone_country' => 'US']]]);
        HomepageSection::create(['type' => 'expert', 'is_active' => true, 'sort' => 1, 'data' => ['heading' => 'Speak to an Expert', 'button_label' => 'Schedule a Call']]);
    }

    public function test_the_expert_button_uses_the_calendly_link_from_site_settings(): void
    {
        $this->home();
        $this->getJson('/api/home')->assertOk()->assertJsonPath('data.expert.button_url', null);
        Setting::create(['key' => 'calendly_link', 'value' => 'https://calendly.com/ace/meeting']);
        $this->getJson('/api/home')->assertOk()->assertJsonPath('data.expert.button_url', 'https://calendly.com/ace/meeting');
    }

    public function test_the_link_is_saved_from_the_schedule_a_call_section(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        Livewire::test(SiteSettings::class)->assertSee('Schedule a call')->set('data.calendly_link', 'https://calendly.com/ace/meeting')->call('save')->assertHasNoErrors();
        $this->assertSame('https://calendly.com/ace/meeting', Setting::where('key', 'calendly_link')->value('value'));
    }
}
