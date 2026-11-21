<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Region;
use App\Models\Slug;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A region lives at the root of the site (/everest-region-treks/), not under /region/. */
class RegionUrlTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_region_url_is_its_slug_at_the_root_and_the_slug_is_registered(): void
    {
        $r = Region::create(['name' => 'Everest Region', 'slug' => 'everest-region-treks']);

        $this->assertSame('/everest-region-treks/', $r->getMenuUrl());
        $this->assertDatabaseHas('slugs', ['slug' => 'everest-region-treks', 'type' => 'region', 'target_id' => $r->id]);

        $r->update(['slug' => 'khumbu-region-treks']);
        $this->assertDatabaseMissing('slugs', ['slug' => 'everest-region-treks']);
        $this->assertDatabaseHas('slugs', ['slug' => 'khumbu-region-treks', 'type' => 'region']);

        $r->delete();
        $this->assertDatabaseMissing('slugs', ['slug' => 'khumbu-region-treks']);
    }

    public function test_the_url_of_a_region_cannot_be_the_url_of_another_page(): void
    {
        Destination::create(['name' => 'Nepal', 'slug' => 'nepal']);

        $rule = \App\Support\SlugRule::for('region', null);
        $failed = null;
        $rule('slug', 'nepal', function ($m) use (&$failed) { $failed = $m; });

        $this->assertNotNull($failed);   // already the destination's address
        $this->assertSame(1, Slug::where('slug', 'nepal')->count());
    }
}
