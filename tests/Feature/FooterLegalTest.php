<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Site settings > Company > Legal: the licence and registration numbers of the footer's copyright line. */
class FooterLegalTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_numbers_reach_the_footer_and_an_empty_one_is_not_sent(): void
    {
        $this->assertSame(['tourism_license_no' => null, 'company_reg_no' => null], $this->getJson('/api/site')->assertOk()->json('data.footer.legal'));

        Setting::updateOrCreate(['key' => 'tourism_license_no'], ['value' => ' 1234/067 ']);
        Setting::updateOrCreate(['key' => 'company_reg_no'], ['value' => '56789']);

        $this->assertSame(['tourism_license_no' => '1234/067', 'company_reg_no' => '56789'], $this->getJson('/api/site')->json('data.footer.legal'));
    }
}
