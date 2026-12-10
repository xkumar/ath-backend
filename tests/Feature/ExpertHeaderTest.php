<?php

namespace Tests\Feature;

use App\Filament\Pages\SiteSettings;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ExpertHeaderTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_expert_can_be_taken_off_the_header(): void
    {
        $this->seed(\Database\Seeders\ReferenceDataSeeder::class);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');
        // saved before the switch existed
        Setting::updateOrCreate(['key' => 'ace_experts'], ['value' => [['name' => 'Kathy', 'phone' => '877 306 0650', 'phone_country' => 'US']]]);

        $this->getJson('/api/site')->assertOk()->assertJsonPath('data.experts.0.show_in_header', true);

        // saving the page without touching it keeps the expert in the header
        $page = Livewire::test(SiteSettings::class)->call('save')->assertHasNoFormErrors();
        $this->getJson('/api/site')->assertJsonPath('data.experts.0.show_in_header', true);

        $key = array_key_first($page->get('data.ace_experts'));
        $page->set("data.ace_experts.{$key}.show_in_header", false)->call('save')->assertHasNoFormErrors();
        $this->getJson('/api/site')->assertJsonPath('data.experts.0.show_in_header', false)->assertJsonPath('data.experts.0.name', 'Kathy');
    }
}
