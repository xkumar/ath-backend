<?php

namespace Tests\Feature;

use App\Filament\Resources\NotFoundLogs\Pages\ManageNotFoundLogs;
use App\Filament\Resources\Redirects\Pages\ManageRedirects;
use App\Models\Destination;
use App\Models\NotFoundLog;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Redirects: the rules, the automatic ones when a slug changes, the API the website reads, the broken-link log and the admin screens. */
class RedirectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Redirect::query()->delete();   // the migration adds the old WordPress addresses; these tests start from an empty list
    }

    private function admin(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');
    }

    public function test_addresses_are_written_one_way(): void
    {
        $this->assertSame('/old/page/', Redirect::normalize('HTTPS://acethehimalaya.com/Old/Page?x=1#top', true));
        $this->assertSame('/a/b/', Redirect::normalize('/a//b'));
        $this->assertSame('/file.pdf', Redirect::normalize('/file.pdf'));
        $this->assertSame('/category/*', Redirect::normalize('category/*', true));
        $this->assertSame('https://example.com/x', Redirect::normalize('https://example.com/x'));

        $r = Redirect::create(['from_path' => '/Old-Page', 'to_path' => 'new-page']);
        $this->assertSame('/old-page/', $r->from_path);
        $this->assertSame('/new-page/', $r->to_path);
        $this->assertSame('', Redirect::create(['from_path' => '/gone', 'to_path' => '/x/', 'status_code' => 410])->to_path);   // a 410 has nowhere to go
    }

    public function test_a_loop_is_detected(): void
    {
        Redirect::create(['from_path' => '/b/', 'to_path' => '/c/']);
        Redirect::create(['from_path' => '/c/', 'to_path' => '/d/']);

        $this->assertTrue(Redirect::wouldLoop('/a/', '/a/'));
        $this->assertTrue(Redirect::wouldLoop('/d/', '/b/'));   // d to b to c to d
        $this->assertFalse(Redirect::wouldLoop('/a/', '/b/'));
    }

    public function test_changing_a_slug_leaves_a_301_from_the_old_address_and_no_chains(): void
    {
        $dest = Destination::create(['name' => 'Nepal', 'slug' => 'nepal']);
        $trip = Trip::create(['title' => 'Trek', 'slug' => 'old-trek', 'destination_id' => $dest->id, 'duration_days' => 5, 'status' => 'published', 'wetravel_ref' => '1']);
        $this->assertSame(0, Redirect::count());   // a new record leaves nothing behind

        $trip->update(['slug' => 'new-trek']);
        $this->assertDatabaseHas('redirects', ['from_path' => '/trip/old-trek/', 'to_path' => '/trip/new-trek/', 'status_code' => 301]);

        // renamed again: the first old address goes straight to the newest one
        $trip->update(['slug' => 'newest-trek']);
        $this->assertDatabaseHas('redirects', ['from_path' => '/trip/old-trek/', 'to_path' => '/trip/newest-trek/']);
        $this->assertDatabaseHas('redirects', ['from_path' => '/trip/new-trek/', 'to_path' => '/trip/newest-trek/']);

        // going back to an old name removes the rule that would send that address away
        $trip->update(['slug' => 'old-trek']);
        $this->assertDatabaseMissing('redirects', ['from_path' => '/trip/old-trek/']);

        $page = Page::create(['title' => 'Offers', 'slug' => 'deals', 'template' => 'default', 'status' => 'published']);
        $page->update(['slug' => 'special-deals']);
        $this->assertDatabaseHas('redirects', ['from_path' => '/deals/', 'to_path' => '/special-deals/']);
    }

    public function test_the_website_gets_only_the_active_rules(): void
    {
        Redirect::create(['from_path' => '/a/', 'to_path' => '/b/']);
        Redirect::create(['from_path' => '/off/', 'to_path' => '/b/', 'is_active' => false]);
        Redirect::create(['from_path' => '/gone/', 'status_code' => 410]);

        $rows = $this->getJson('/api/redirects')->assertOk()->json('data');
        $this->assertEqualsCanonicalizing([['from' => '/a/', 'to' => '/b/', 'status' => 301], ['from' => '/gone/', 'to' => '', 'status' => 410]], $rows);
    }

    public function test_hits_are_counted_only_for_the_website(): void
    {
        config(['services.frontend.revalidate_secret' => 'secret']);
        Redirect::create(['from_path' => '/a/', 'to_path' => '/b/']);

        $this->postJson('/api/redirects/hits', ['hits' => ['/a/' => 3]])->assertForbidden();
        $this->postJson('/api/redirects/hits', ['hits' => ['/a/' => 3, '/A/' => 2]], ['x-revalidate-secret' => 'secret'])->assertOk();
        $this->assertSame(5, Redirect::where('from_path', '/a/')->value('hits'));
    }

    public function test_missing_addresses_are_logged_counted_and_filtered(): void
    {
        Redirect::create(['from_path' => '/known/', 'to_path' => '/b/']);
        $this->postJson('/api/not-found', ['path' => '/Old-Page?x=1', 'referrer' => 'https://google.com/'])->assertOk();
        $this->postJson('/api/not-found', ['path' => '/old-page/'])->assertOk();
        $this->postJson('/api/not-found', ['path' => '/wp-login.php'])->assertOk();    // a bot
        $this->postJson('/api/not-found', ['path' => '/known/'])->assertOk();          // already has a rule
        $this->postJson('/api/not-found', ['path' => str_repeat('a', 400)])->assertUnprocessable();

        $this->assertSame(1, NotFoundLog::count());
        $log = NotFoundLog::first();
        $this->assertSame('/old-page/', $log->path);
        $this->assertSame(2, $log->hits);
        $this->assertSame('https://google.com/', $log->referrer);
    }

    public function test_the_admin_can_add_a_redirect_and_is_stopped_from_hiding_a_live_page_or_making_a_loop(): void
    {
        $this->admin();
        Destination::create(['name' => 'Nepal', 'slug' => 'nepal']);

        Livewire::test(ManageRedirects::class)->assertSee('Import CSV')
            ->callAction('create', ['from_path' => '/old-news', 'to_path' => '/blog/', 'status_code' => 301, 'is_active' => true])->assertHasNoActionErrors();
        $this->assertDatabaseHas('redirects', ['from_path' => '/old-news/', 'to_path' => '/blog/']);

        Livewire::test(ManageRedirects::class)->callAction('create', ['from_path' => '/nepal/', 'to_path' => '/blog/', 'status_code' => 301])->assertHasActionErrors(['from_path']);   // a live page
        Livewire::test(ManageRedirects::class)->callAction('create', ['from_path' => '/OLD-news', 'to_path' => '/x/', 'status_code' => 301])->assertHasActionErrors(['from_path']);       // already there
        Livewire::test(ManageRedirects::class)->callAction('create', ['from_path' => '/blog/', 'to_path' => '/old-news/', 'status_code' => 301])->assertHasActionErrors(['to_path']);    // a circle
    }

    public function test_a_csv_file_is_imported(): void
    {
        $f = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($f, "from,to,status,note\n/one,/uno/,301,first\n/two,/dos/\n/three,,410\n/bad\n/four,/four/\n");
        Redirect::create(['from_path' => '/one/', 'to_path' => '/old-target/']);

        $r = ManageRedirects::importCsv($f);
        $this->assertSame(['added' => 2, 'updated' => 1, 'skipped' => 2], array_diff_key($r, ['problems' => 1]));
        $this->assertSame('/uno/', Redirect::where('from_path', '/one/')->value('to_path'));
        $this->assertSame(410, Redirect::where('from_path', '/three/')->value('status_code'));
        $this->assertDatabaseMissing('redirects', ['from_path' => '/four/']);   // it would loop onto itself
    }

    public function test_a_broken_link_becomes_a_redirect_with_one_action(): void
    {
        $this->admin();
        $log = NotFoundLog::create(['path' => '/old-trek/', 'hits' => 4, 'last_seen_at' => now()]);

        Livewire::test(ManageNotFoundLogs::class)->assertSee('/old-trek/')
            ->callTableAction('redirect', $log, ['to_path' => '/trip/new-trek/', 'status_code' => 301])->assertHasNoTableActionErrors();

        $this->assertDatabaseHas('redirects', ['from_path' => '/old-trek/', 'to_path' => '/trip/new-trek/']);
        $this->assertDatabaseMissing('not_found_logs', ['path' => '/old-trek/']);
    }
}
