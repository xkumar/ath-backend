<?php

namespace Tests\Feature;

use App\Filament\Pages\SiteSettings;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminScreensTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
    }

    public function test_every_resource_list_create_and_edit_screen_opens(): void
    {
        $count = 0;
        foreach (Filament::getResources() as $resource) {
            $pages = $resource::getPages();
            foreach (['index', 'create'] as $name) {
                if (isset($pages[$name])) {
                    Livewire::test($pages[$name]->getPage())->assertSuccessful();
                    $count++;
                }
            }
            $record = $resource::getModel()::query()->first();
            if ($record && isset($pages['view'])) {
                Livewire::test($pages['view']->getPage(), ['record' => $record->getKey()])->assertSuccessful();
                $count++;
            }
            if ($record && isset($pages['edit'])) {
                Livewire::test($pages['edit']->getPage(), ['record' => $record->getKey()])->assertSuccessful();
                $count++;
            }
        }
        $this->assertGreaterThan(30, $count);
    }

    public function test_site_settings_save(): void
    {
        Livewire::test(SiteSettings::class)->assertSuccessful()
            ->fillForm(['email' => 'info@example.com', 'tripadvisor_review_count' => 3700])
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame('info@example.com', Setting::where('key', 'email')->first()->value);
        $this->assertEquals(3700, Setting::where('key', 'tripadvisor_review_count')->first()->value);
    }

    public function test_activity_types_keep_their_key_when_renamed_and_new_ones_get_one(): void
    {
        $page = Livewire::test(SiteSettings::class);
        $types = collect($page->get('data.day_activity_types'))->values()->all();
        $trek = collect($types)->search(fn ($t) => $t['key'] === 'trek');
        $types[$trek]['name'] = 'Trekking';
        $types[] = ['name' => 'Heli Landing', 'icon' => 'heli', 'suffix' => false, 'key' => null];

        $page->fillForm(['day_activity_types' => $types])->call('save')->assertHasNoFormErrors();

        $saved = collect(\App\Support\ActivityTypes::all());
        $this->assertSame('Trekking', $saved->firstWhere('key', 'trek')['name']);   // renamed, same key
        $this->assertNotNull($saved->firstWhere('name', 'Heli Landing')['key']);
        $this->assertSame('Trekking duration', \App\Support\ActivityTypes::present('trek')['label']);
    }

    public function test_site_settings_new_sections_save_and_reach_the_public_api(): void
    {
        $logo = \Awcodes\Curator\Models\Media::create(['disk' => \Awcodes\Curator\Components\Forms\CuratorPicker::make('x')->getDiskName(), 'directory' => 'media', 'path' => 'media/logo.jpg', 'name' => 'logo', 'ext' => 'jpg', 'type' => 'image/jpeg', 'visibility' => 'public']);
        // pictures are chosen in the media library; here they are stored the way the picker stores them (the media id)
        Setting::updateOrCreate(['key' => 'site_logo'], ['value' => $logo->id]);
        Setting::updateOrCreate(['key' => 'co2_logo'], ['value' => $logo->id]);
        Setting::updateOrCreate(['key' => 'recommended'], ['value' => [['name' => 'Lonely Planet', 'logo' => $logo->id]]]);
        Setting::updateOrCreate(['key' => 'ace_experts'], ['value' => [['name' => 'Pema Sherpa', 'photo' => $logo->id, 'phone_country' => 'NP', 'phone' => '985 1233710', 'whatsapp' => true]]]);

        // saving the page again must not lose the pictures
        Livewire::test(SiteSettings::class)->assertSuccessful()
            ->fillForm([
                'landlines' => [['number' => '+977 1 4701888']],
                'sos_whatsapp' => '+977 985 1233710', 'sos_mobile' => '+977 984 0000000',
                'exped_review_count' => 120, 'exped_url' => 'https://exped.example/ace',
                'co2_show' => true, 'facebook' => 'https://facebook.com/ace',
            ])->call('save')->assertHasNoFormErrors();

        $d = $this->getJson('/api/site')->assertOk()->json('data');
        $this->assertSame('+977 985 1233710', $d['experts'][0]['phone']);
        $this->assertSame('https://wa.me/9779851233710', $d['experts'][0]['whatsapp_url']);
        $this->assertNotNull($d['experts'][0]['photo']['url']);
        $this->assertSame(['+977 1 4701888'], $d['head_office']['landlines']);
        $this->assertSame('+977 984 0000000', $d['sos']['mobile']);
        $this->assertSame(120, $d['reviews']['exped']['count']);
        $this->assertTrue($d['co2']['show']);
        $this->assertNotNull($d['co2']['logo']['url']);
        $this->assertNotNull($d['recommended'][0]['logo']['url']);
        $this->assertNotNull($d['logo']['url']);
        $this->assertSame('https://facebook.com/ace', $d['social']['facebook']);
    }
}
