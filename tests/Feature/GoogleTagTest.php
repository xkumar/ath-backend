<?php

namespace Tests\Feature;

use App\Filament\Pages\SiteSettings;
use App\Models\Setting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class GoogleTagTest extends TestCase
{
    use RefreshDatabase;

    private function as(string $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]));
        Filament::setCurrentPanel('admin');
    }

    public function test_an_admin_saves_the_tag_manager_id_and_the_website_gets_it(): void
    {
        $this->assertNull($this->getJson('/api/site')->json('data.gtm_id'));
        $this->as('admin');

        Livewire::test(SiteSettings::class)->assertSee('Google Tag Manager ID')->set('data.gtm_id', 'gtm-abc1234')->call('save')->assertHasNoErrors();
        $this->assertSame('GTM-ABC1234', $this->getJson('/api/site')->json('data.gtm_id'));

        Livewire::test(SiteSettings::class)->set('data.gtm_id', '<script>alert(1)</script>')->call('save')->assertHasErrors('data.gtm_id');
        Livewire::test(SiteSettings::class)->set('data.gtm_id', '')->call('save')->assertHasNoErrors();
        $this->assertNull($this->getJson('/api/site')->json('data.gtm_id'));
    }

    public function test_other_roles_cannot_see_or_change_it(): void
    {
        Setting::updateOrCreate(['key' => 'gtm_id'], ['value' => 'GTM-KEEP123']);

        foreach (['editor', 'sales'] as $role) {
            $this->as($role);
            Livewire::test(SiteSettings::class)->assertDontSee('Google Tag Manager ID')->set('data.gtm_id', 'GTM-EVIL999')->call('save')->assertHasNoErrors();
            $this->assertSame('GTM-KEEP123', $this->getJson('/api/site')->json('data.gtm_id'), $role);
        }
    }
}
