<?php

namespace Tests\Feature;

use App\Filament\Resources\Icons\Pages\ManageIcons;
use App\Models\Icon;
use App\Models\User;
use App\Support\IconRegistry;
use App\Support\SvgSanitizer;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class IconAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_sanitizer_keeps_shapes_and_removes_anything_that_runs(): void
    {
        $c = SvgSanitizer::clean('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" onload="x()"><script>alert(1)</script><path d="M1 1h4" stroke="currentColor" onclick="y()"/><image href="http://evil.test/a.png"/><circle cx="5" cy="5" r="2" fill="url(http://evil.test/x)"/><g><rect width="3" height="3" style="x:y"/></g></svg>');
        $this->assertSame('0 0 24 24', $c['view_box']);
        $this->assertStringContainsString('<path d="M1 1h4" stroke="currentColor"/>', $c['body']);
        $this->assertStringNotContainsString('script', $c['body']);
        $this->assertStringNotContainsString('onclick', $c['body']);
        $this->assertStringNotContainsString('image', $c['body']);
        $this->assertStringNotContainsString('evil', $c['body']);
        $this->assertStringNotContainsString('style', $c['body']);
        $this->assertStringContainsString('<rect width="3" height="3"/>', $c['body']);
    }

    public function test_the_sanitizer_refuses_what_is_not_an_icon(): void
    {
        foreach (['', 'hello', '<svg viewBox="0 0 24 24"></svg>', '<svg><path d="M1 1"/></svg>', '<html><body/></html>'] as $bad) {
            try {
                SvgSanitizer::clean($bad);
                $this->fail('accepted: '.$bad);
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_icons_are_listed_added_replaced_and_served_to_the_site(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');
        $builtin = Icon::where('set', 'trip')->where('name', 'altitude')->firstOrFail();   // copied in by the migration
        $this->assertTrue($builtin->is_builtin);

        // a new icon
        Livewire::test(ManageIcons::class)->assertSuccessful()->searchTable('altitude')->assertCanSeeTableRecords([$builtin])
            ->callAction('create', ['set' => 'trip', 'name' => 'tent-camp', 'label' => 'Tent', 'svg' => '<svg viewBox="0 0 24 24"><path d="M3 20 12 5l9 15Z"/></svg>'])->assertHasNoFormErrors();
        $this->assertSame('<path d="M3 20 12 5l9 15Z"/>', Icon::where('name', 'tent-camp')->value('body'));

        // replace a built-in icon, then reset it
        $old = $builtin->body;
        Livewire::test(ManageIcons::class)->callAction(TestAction::make('edit')->table($builtin), ['label' => 'Peak', 'svg' => '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="8"/></svg>'])->assertHasNoFormErrors();
        $this->assertSame('<circle cx="12" cy="12" r="8"/>', $builtin->fresh()->body);
        $this->assertSame('<circle cx="12" cy="12" r="8"/>', $this->getJson('/api/icons')->json('data.trip-altitude.body'));   // the site gets the new drawing
        Livewire::test(ManageIcons::class)->callAction(TestAction::make('reset')->table($builtin));
        $this->assertSame($old, $builtin->fresh()->body);

        // the activity picker lists the new group's icons too
        Icon::create(['set' => 'activity', 'name' => 'tent', 'label' => 'Tent', 'view_box' => '0 0 24 24', 'body' => '<path d="M3 20 12 5l9 15Z"/>']);
        $this->assertTrue(IconRegistry::has('activity', 'tent'));
        $this->assertArrayHasKey('tent', \App\Support\ActivityIcons::options());
    }
}
