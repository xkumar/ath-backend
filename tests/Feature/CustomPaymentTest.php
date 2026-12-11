<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Payment;
use App\Models\Trip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CustomPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['challenges.cloudflare.com/*' => fn () => Http::response(['success' => $this->humanCheckPasses])]);
    }

    private bool $humanCheckPasses = true;

    private function trip(): Trip
    {
        $dest = Destination::create(['name' => 'Nepal', 'slug' => 'nepal']);

        return Trip::create(['title' => 'Everest Base Camp Trek', 'slug' => 'ebc', 'destination_id' => $dest->id, 'duration_days' => 14, 'status' => 'published']);
    }

    private function body(array $over = []): array
    {
        return array_merge(['name' => 'Jo Walker', 'email' => 'jo@example.com', 'paying_for' => 'other', 'other_text' => 'Airport pickup', 'amount' => 250, 'remarks' => '', 'cf-turnstile-response' => 'ok'], $over);
    }

    public function test_the_form_gets_the_trips_the_fee_and_the_limits(): void
    {
        $t = $this->trip();
        $d = $this->getJson('/api/pay')->assertOk()->json('data');
        $this->assertSame([['id' => $t->id, 'title' => 'Everest Base Camp Trek']], $d['trips']);
        $this->assertEquals(3.5, $d['fee_percent']);
        $this->assertEquals(1, $d['min']);
    }

    public function test_a_payment_for_a_trip_adds_the_fee_and_starts_the_bank_page(): void
    {
        $t = $this->trip();
        $r = $this->postJson('/api/pay', $this->body(['paying_for' => (string) $t->id, 'other_text' => '', 'amount' => 500, 'remarks' => 'Balance, March group']))->assertCreated();
        $p = Payment::where('reference', $r->json('payment'))->firstOrFail();
        $this->assertSame('pay_page', $p->kind);
        $this->assertNull($p->booking_id);
        $this->assertSame([50000, 1750, 51750], [$p->amount_cents, $p->fee_cents, $p->total_cents]);   // 3.5% on top
        $this->assertSame('Everest Base Camp Trek', $p->purpose);
        $this->assertSame('Balance, March group', $p->note);
        $this->assertNotEmpty($r->json('pay_url'));
    }

    public function test_other_needs_a_description_and_is_saved_with_it(): void
    {
        $this->postJson('/api/pay', $this->body(['other_text' => '']))->assertStatus(422)->assertJsonValidationErrors('other_text');
        $r = $this->postJson('/api/pay', $this->body())->assertCreated();
        $this->assertSame('Other: Airport pickup', Payment::where('reference', $r->json('payment'))->value('purpose'));
    }

    public function test_the_amount_must_be_inside_the_limits_and_the_trip_must_exist(): void
    {
        $this->postJson('/api/pay', $this->body(['amount' => 0.5]))->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->postJson('/api/pay', $this->body(['amount' => 99999]))->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->postJson('/api/pay', $this->body(['paying_for' => '9999']))->assertStatus(422)->assertJsonValidationErrors('paying_for');
        $this->postJson('/api/pay', $this->body(['email' => 'nope']))->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_a_failed_human_check_stops_the_payment(): void
    {
        $this->humanCheckPasses = false;
        $this->postJson('/api/pay', $this->body())->assertStatus(422)->assertJsonValidationErrors('turnstile');
        $this->assertSame(0, Payment::count());
    }
}
