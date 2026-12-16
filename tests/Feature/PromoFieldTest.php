<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\PromoCode;
use App\Models\Trip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The booking form asks for a promo code only when there is one that can be used on the trip. */
class PromoFieldTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_trip_says_whether_a_promo_code_can_be_used_right_now(): void
    {
        PromoCode::query()->forceDelete();
        $nepal = Destination::firstOrCreate(['slug' => 'nepal'], ['name' => 'Nepal', 'is_active' => true]);
        $trip = Trip::create(['title' => 'Promo Trek', 'slug' => 'promo-trek', 'status' => 'published', 'destination_id' => $nepal->id, 'duration_days' => 5]);
        $has = fn () => $this->getJson('/api/trips/promo-trek')->assertOk()->json('data.booking.promo');

        $this->assertFalse($has());

        $code = PromoCode::create(['code' => 'ACE5', 'type' => 'percent', 'value' => 5, 'is_active' => true]);
        $this->assertTrue($has());

        foreach ([['is_active' => false], ['ends_at' => now()->subDay()], ['starts_at' => now()->addDay()], ['scope' => [$trip->id + 999]], ['max_uses' => 1, 'used_count' => 1]] as $unusable) {
            $code->update($unusable);
            $this->assertFalse($has(), json_encode($unusable));
            $code->update(['is_active' => true, 'ends_at' => null, 'starts_at' => null, 'scope' => null, 'max_uses' => null, 'used_count' => 0]);
        }

        $code->update(['scope' => [$trip->id]]);
        $this->assertTrue($has());
    }
}
