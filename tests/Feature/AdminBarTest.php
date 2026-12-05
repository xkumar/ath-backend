<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Page;
use App\Models\Region;
use App\Models\Trip;
use App\Models\User;
use App\Support\AdminBar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminBarTest extends TestCase
{
    use RefreshDatabase;

    private function bar(string $path, string $role = 'admin'): ?array
    {
        $this->actingAs(User::factory()->create(['role' => $role]));

        return $this->getJson('/api/admin-bar?path='.urlencode($path))->assertOk()->json('data');
    }

    public function test_visitors_and_sales_get_no_bar(): void
    {
        $this->getJson('/api/admin-bar?path=/')->assertOk()->assertJsonPath('data', null);
        $this->assertNull($this->bar('/', 'sales'));
    }

    public function test_each_address_gets_its_edit_link(): void
    {
        config(['app.url' => 'https://example.test/backend']);
        $nepal = Destination::firstOrCreate(['slug' => 'nepal'], ['name' => 'Nepal']);
        $trip = Trip::create(['title' => 'Bar Trek', 'slug' => 'bar-trek', 'status' => 'draft', 'duration_days' => 5, 'destination_id' => $nepal->id]);
        $region = Region::create(['name' => 'Bar Region', 'slug' => 'bar-region', 'destination_id' => $nepal->id]);
        $videos = Page::where('slug', 'video-reviews')->firstOrFail();

        $d = $this->bar('/trip/bar-trek/', 'editor');
        $this->assertSame('Edit trip', $d['edit']['label']);
        $this->assertSame("https://example.test/backend/admin/trips/{$trip->getRouteKey()}/edit", $d['edit']['url']);
        $this->assertTrue($d['edit']['hidden']);
        $this->assertSame('https://example.test/backend/admin', $d['dashboard']);
        $this->assertSame(['Trip', 'Blog post', 'Page', 'Team member'], array_column($d['create'], 'label'));

        $this->assertSame('Edit destination', $this->bar('/nepal/')['edit']['label']);
        $this->assertStringEndsWith("/admin/regions?tableAction=edit&tableActionRecord={$region->id}", $this->bar('/bar-region/')['edit']['url']);

        $d = $this->bar('/video-reviews/');
        $this->assertStringEndsWith("/admin/pages/{$videos->getRouteKey()}/edit", $d['edit']['url']);
        $this->assertSame('Video reviews', $d['more'][0]['label']);

        $this->assertSame('Edit home page', $this->bar('/')['edit']['label']);
        $this->assertNull($this->bar('/no-such-page/')['edit']);
    }

    public function test_admin_screens_mark_the_browser_and_logout_clears_it(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'editor']));
        $this->get('/admin')->assertOk()->assertCookie(AdminBar::COOKIE);
        $this->post('/admin/logout')->assertCookieExpired(AdminBar::COOKIE);
    }
}
