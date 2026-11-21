<?php

namespace Tests\Feature;

use App\Support\ActivityIcons;
use App\Support\ActivityTypes;
use App\Support\IconRegistry;
use Tests\TestCase;

class IconRegistryTest extends TestCase
{
    public function test_the_registry_lists_the_icons_built_from_the_svg_files(): void
    {
        $this->assertArrayHasKey('trip-altitude', IconRegistry::all());
        $this->assertSame('Trekker', IconRegistry::set('activity')['walk']['label']);
        $this->assertTrue(IconRegistry::has('day', 'meals'));
        $this->assertFalse(IconRegistry::has('day', 'nope'));
    }

    public function test_activity_choices_come_from_the_registry_and_the_api_sends_the_icon_key(): void
    {
        $this->assertCount(count(IconRegistry::set('activity')), ActivityIcons::options());
        $this->assertSame('walk', ActivityTypes::present('trek')['icon']);
        $this->assertSame('car', ActivityTypes::present('drive')['icon']);
        $this->assertSame('walk', ActivityIcons::key('missing-icon'));   // an unknown key falls back to the trekker
    }
}
