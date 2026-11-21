<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_log_in_and_open_dashboard(): void
    {
        Filament::setCurrentPanel('admin');
        User::factory()->create(['email' => 'a@b.test', 'password' => 'secret-pass-1', 'role' => 'admin']);

        Livewire::test(Login::class)->fillForm(['email' => 'a@b.test', 'password' => 'secret-pass-1'])
            ->call('authenticate')->assertHasNoFormErrors()->assertRedirect();
        $this->assertAuthenticated();
        $this->get('/admin')->assertOk();
    }
}
