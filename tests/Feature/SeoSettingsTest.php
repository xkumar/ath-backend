<?php

namespace Tests\Feature;

use App\Filament\Pages\SiteSettings;
use App\Models\Post;
use App\Models\Setting;
use App\Models\User;
use App\Support\SeoSettings;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SeoSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_site_api_sends_search_engine_facts_with_defaults_and_saved_changes(): void
    {
        $seo = $this->getJson('/api/site')->assertOk()->json('data.seo');
        $this->assertSame('Ace the Himalaya', $seo['legal_name']);
        $this->assertSame(['Nepal', 'Bhutan', 'Tibet'], $seo['area_served']);
        $this->assertTrue($seo['on']['agency'] && $seo['on']['faq']);
        $this->assertSame(['lat' => 27.7152, 'lng' => 85.3123], $seo['geo']);

        Setting::updateOrCreate(['key' => 'seo_legal_name'], ['value' => 'Ace the Himalaya Pvt. Ltd.']);
        Setting::updateOrCreate(['key' => 'seo_registered_name'], ['value' => 'Ace the Himalaya Pvt. Ltd.']);
        Setting::updateOrCreate(['key' => 'seo_map_link'], ['value' => 'https://maps.app.goo.gl/Et5BehHpgu1XPXBW9']);
        Setting::updateOrCreate(['key' => 'seo_faq_on'], ['value' => false]);
        Setting::updateOrCreate(['key' => 'seo_awards'], ['value' => ['Best of the Best 2026']]);   // a simple repeater saves plain texts
        $seo = $this->getJson('/api/site')->json('data.seo');
        $this->assertSame('Ace the Himalaya Pvt. Ltd.', $seo['legal_name']);
        $this->assertSame('Ace the Himalaya Pvt. Ltd.', $seo['registered_name']);
        $this->assertSame('https://maps.app.goo.gl/Et5BehHpgu1XPXBW9', $seo['map_link']);
        $this->assertFalse($seo['on']['faq']);
        $this->assertSame(['Best of the Best 2026'], $seo['awards']);
    }

    public function test_there_are_no_ratings_or_phone_numbers_stored_in_the_search_engine_settings(): void
    {
        // phone, e-mail, address, hours, social links and logo are read from the other settings, never typed twice
        $this->assertSame([], array_values(array_filter(array_keys(SeoSettings::DEFAULTS), fn ($k) => preg_match('/rating|review|phone|email|hours|social|logo/', $k))));
    }

    public function test_site_settings_shows_the_search_engines_section(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        Livewire::test(SiteSettings::class)->assertSuccessful()->assertSee('Search engines')->assertSee('Switch schema blocks on or off')->assertSet('data.seo_country_code', 'NP');
    }

    public function test_a_blog_post_sends_its_faqs_and_drops_incomplete_ones(): void
    {
        $post = Post::create(['title' => 'FAQ post', 'slug' => 'faq-post', 'body' => '<h2>One</h2><p>Text</p>', 'status' => 'published', 'published_at' => now()->subDay(),
            'faqs' => [['question' => 'Is it hard?', 'answer' => 'Not really.'], ['question' => 'No answer', 'answer' => ''], ['question' => '', 'answer' => 'No question']]]);
        $d = $this->getJson('/api/posts/'.$post->slug)->assertOk()->json('data');
        $this->assertSame([['question' => 'Is it hard?', 'answer' => 'Not really.']], $d['faqs']);

        $plain = Post::create(['title' => 'No FAQ', 'slug' => 'no-faq', 'body' => '<p>Text</p>', 'status' => 'published', 'published_at' => now()->subDay()]);
        $this->assertSame([], $this->getJson('/api/posts/'.$plain->slug)->json('data.faqs'));
    }

    public function test_the_post_form_has_the_faq_list(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $post = Post::create(['title' => 'Form post', 'slug' => 'form-post', 'body' => '<p>x</p>', 'status' => 'draft']);
        Livewire::test(\App\Filament\Resources\Posts\Pages\EditPost::class, ['record' => $post->id])->assertSuccessful()->assertSee('FAQs (optional)');
    }
}
