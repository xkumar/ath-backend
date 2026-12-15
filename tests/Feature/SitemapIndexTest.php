<?php

namespace Tests\Feature;

use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\TestDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The sitemap is an index of smaller ones (one for each kind of page, and one for the pictures of each kind). */
class SitemapIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_index_lists_the_kinds_that_have_pages_and_the_picture_sitemaps(): void
    {
        $this->seed([ReferenceDataSeeder::class, TestDataSeeder::class]);
        $kinds = collect($this->getJson('/api/sitemap/types')->assertOk()->json('data'));

        $this->assertTrue($kinds->pluck('name')->contains('trip'));
        $this->assertTrue($kinds->pluck('name')->contains('page'));
        $this->assertSame(\App\Models\Trip::published()->count(), $kinds->firstWhere('name', 'trip')['count']);
        $this->assertNotNull($kinds->firstWhere('name', 'trip')['lastmod']);
        $this->assertNull($kinds->firstWhere('name', 'images-trips')['lastmod'] ?? null);
    }

    public function test_each_sitemap_holds_only_its_kind_and_the_flat_list_is_all_of_them(): void
    {
        $this->seed([ReferenceDataSeeder::class, TestDataSeeder::class]);

        $trips = collect($this->getJson('/api/sitemap/trip')->assertOk()->json('data'));
        $this->assertTrue($trips->every(fn ($e) => str_starts_with($e['path'], '/trip/')));
        $pages = collect($this->getJson('/api/sitemap/page')->assertOk()->json('data'));
        $this->assertSame('/', $pages->first()['path']);
        $this->assertFalse($pages->contains(fn ($e) => str_starts_with($e['path'], '/trip/')));

        $flat = collect($this->getJson('/api/sitemap')->assertOk()->json('data'))->pluck('path');
        $all = collect(['page', 'trip', 'destination', 'activity', 'region', 'post', 'category', 'team'])->flatMap(fn ($t) => collect($this->getJson("/api/sitemap/{$t}")->json('data'))->pluck('path'));
        $this->assertEqualsCanonicalizing($flat->all(), $all->all());   // nothing is lost or listed twice by splitting
        $this->assertSame($flat->count(), $flat->unique()->count());
    }

    public function test_the_picture_sitemap_lists_a_trips_pictures_with_their_text(): void
    {
        $this->seed([ReferenceDataSeeder::class, TestDataSeeder::class]);
        $trip = \App\Models\Trip::published()->first();
        $m = \Awcodes\Curator\Models\Media::unguarded(fn () => \Awcodes\Curator\Models\Media::create(['disk' => 'public', 'directory' => '2024/03', 'visibility' => 'public', 'name' => 'kala', 'path' => '2024/03/kala.jpg', 'ext' => 'jpg', 'type' => 'image/jpeg', 'size' => 1, 'alt' => 'Kala Patthar at dawn', 'title' => 'Kala Patthar', 'caption' => 'Sunrise at Kala Patthar']));
        $trip->update(['card_image_id' => $m->id]);

        $rows = collect($this->getJson('/api/sitemap/images-trips')->assertOk()->json('data'));
        $row = $rows->firstWhere('path', '/trip/'.$trip->slug.'/');

        $this->assertSame('/storage/2024/03/kala.jpg', $row['images'][0]['path']);
        $this->assertSame('Kala Patthar', $row['images'][0]['title']);
        $this->assertSame('Sunrise at Kala Patthar', $row['images'][0]['caption']);
        $this->assertFalse($rows->contains(fn ($r) => empty($r['images'])));       // a page with no picture is not listed
    }

    public function test_an_unknown_sitemap_is_not_found(): void
    {
        $this->getJson('/api/sitemap/nope')->assertNotFound();
    }

    public function test_the_site_map_page_lists_every_published_trip_once_under_its_destination_and_activity(): void
    {
        $this->seed([ReferenceDataSeeder::class, TestDataSeeder::class]);
        $d = $this->getJson('/api/site-map')->assertOk()->json('data');

        $urls = collect($d['destinations'])->flatMap(fn ($x) => collect($x['activities'])->flatMap(fn ($a) => collect($a['trips'])->pluck('url'))->merge(collect($x['more_trips'])->pluck('url')))->merge(collect($d['more_trips'])->pluck('url'));
        $published = \App\Models\Trip::published()->get()->map(fn ($t) => '/trip/'.$t->slug.'/');
        $this->assertEqualsCanonicalizing($published->all(), $urls->all());   // every published trip, none twice
        $this->assertSame($urls->count(), $urls->unique()->count());

        // a draft trip and a draft post are not on it; a page of the company is
        $trip = \App\Models\Trip::published()->first();
        $trip->update(['status' => 'draft']);
        $after = collect($this->getJson('/api/site-map')->json('data.destinations'))->flatMap(fn ($x) => collect($x['activities'])->flatMap(fn ($a) => collect($a['trips'])->pluck('url')))->merge(collect($this->getJson('/api/site-map')->json('data.more_trips'))->pluck('url'));
        $this->assertFalse($after->contains('/trip/'.$trip->slug.'/'));

        \App\Models\Page::create(['title' => 'Our Story', 'slug' => 'our-story', 'template' => 'default', 'status' => 'published']);
        $this->assertContains('/our-story/', collect($this->getJson('/api/site-map')->json('data.company'))->pluck('url')->all());
    }

    public function test_the_site_map_page_itself_is_in_the_page_sitemap(): void
    {
        $this->seed([ReferenceDataSeeder::class, TestDataSeeder::class]);
        $this->assertContains('/site-map/', collect($this->getJson('/api/sitemap/page')->json('data'))->pluck('path')->all());
    }
}
