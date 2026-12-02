<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Author;
use App\Support\PostBody;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BlogPostApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_body_gets_heading_ids_table_of_contents_and_reading_time(): void
    {
        $r = PostBody::prepare('<h2>1. Check the licence</h2><p>'.str_repeat('word ', 420).'</p><h2>1. Check the licence</h2><table><tr><td>x</td></tr></table>');
        $this->assertSame(3, $r['minutes']);
        $this->assertSame(['1-check-the-licence', '1-check-the-licence-2'], array_column($r['toc'], 'id'));
        $this->assertStringContainsString('<h2 id="1-check-the-licence">', $r['html']);
        $this->assertStringContainsString('<div class="bs-table"><table>', $r['html']);
    }

    public function test_a_table_with_a_bold_first_row_gets_a_real_header_and_images_are_prepared(): void
    {
        $r = PostBody::prepare('<table><tbody><tr><td><strong>Area</strong></td><td><strong>Height</strong></td></tr><tr><td>Jagat</td><td>1,340 m</td></tr></tbody></table><p><a href="https://example.com">x</a><img src="/storage/blog/a.jpg" alt="a"></p>');
        $this->assertStringContainsString('<thead><tr><th scope="col">Area</th><th scope="col">Height</th></tr></thead>', $r['html']);
        $this->assertStringContainsString('<a href="https://example.com" target="_blank" rel="noopener">', $r['html']);
        $r2 = PostBody::prepare('<p><a href="/trip/x/">t</a> <a href="#top">up</a> <a href="mailto:a@b.c">m</a></p>');
        $this->assertStringContainsString('<a href="/trip/x/" target="_blank" rel="noopener">', $r2['html']);
        $this->assertStringContainsString('<a href="#top">', $r2['html']);
        $this->assertStringContainsString('<a href="mailto:a@b.c">', $r2['html']);
        $this->assertStringContainsString('loading="lazy"', $r['html']);
        $this->assertStringContainsString(rtrim(config('app.url'), '/').'/storage/blog/a.jpg', $r['html']);
    }

    public function test_a_picture_paragraph_from_the_editor_becomes_a_figure_with_caption(): void
    {
        $r = PostBody::prepare('<p>Intro</p><p><img src="http://x.test/storage/a.jpg" alt="A" width="1200" height="800" style="width: 1200px; height: 800px;">The caption</p><p>After</p>');
        $this->assertStringContainsString('<figure><img', $r['html']);
        $this->assertStringContainsString('<figcaption>The caption</figcaption></figure>', $r['html']);
        $this->assertStringNotContainsString('style=', $r['html']);
        $this->assertStringContainsString('<p>Intro</p>', $r['html']);
    }

    public function test_a_library_picture_gets_its_size_alt_and_caption_from_the_library(): void
    {
        \Awcodes\Curator\Models\Media::create(['disk' => 'public', 'directory' => 'blog', 'name' => 'peak', 'path' => 'blog/peak.jpg', 'ext' => 'jpg', 'type' => 'image/jpeg', 'width' => 1200, 'height' => 800, 'alt' => 'The peak', 'caption' => 'Manaslu from the trail']);
        $r = PostBody::prepare('<p>Intro</p><p><img src="/storage/blog/peak.jpg" alt="" style="width: 300px"></p><p>After</p>');
        $this->assertStringContainsString('width="1200"', $r['html']);
        $this->assertStringContainsString('height="800"', $r['html']);
        $this->assertStringContainsString('alt="The peak"', $r['html']);
        $this->assertStringContainsString('<figcaption>Manaslu from the trail</figcaption>', $r['html']);
        // a paragraph that ran on after the caption stays a paragraph of its own
        $r = PostBody::prepare('<p><img src="/storage/blog/peak.jpg" alt="The peak">Manaslu from the trailThe next paragraph starts here.</p>');
        $this->assertStringContainsString('<figcaption>Manaslu from the trail</figcaption></figure><p>The next paragraph starts here.</p>', $r['html']);
        // a caption that goes on after the picture's own text, typed with a space, is one caption
        $r = PostBody::prepare('<p><img src="/storage/blog/peak.jpg" alt="The peak">Manaslu from the trail during the Manaslu Circuit Trek</p>');
        $this->assertStringContainsString('<figcaption>Manaslu from the trail during the Manaslu Circuit Trek</figcaption></figure>', $r['html']);
        $this->assertStringNotContainsString('<p>during', $r['html']);
        // a caption typed in the editor is kept instead
        $r = PostBody::prepare('<p><img src="http://other.test/storage/blog/peak.jpg" alt="x">My own caption</p>');
        $this->assertStringContainsString('<figcaption>My own caption</figcaption>', $r['html']);
    }

    public function test_post_api_returns_tags_author_toc_and_hides_drafts(): void
    {
        $author = Author::create(['name' => 'Prem Khatry', 'slug' => 'prem', 'role' => 'Founder', 'bio' => 'Short bio.', 'is_active' => true]);
        Post::create(['title' => 'Best time', 'slug' => 'best-time', 'status' => 'published', 'published_at' => now()->subDay(), 'author_id' => $author->id,
            'tags' => ['Planning', 'Safety'], 'excerpt' => 'When to go.', 'body' => '<h2>Spring</h2><p>Warm.</p>']);
        Post::create(['title' => 'Draft', 'slug' => 'draft', 'status' => 'draft', 'body' => '<p>x</p>']);

        $this->getJson('/api/posts/best-time')->assertOk()
            ->assertJsonPath('data.tags', ['Planning', 'Safety'])->assertJsonPath('data.author.name', 'Prem Khatry')->assertJsonPath('data.author.bio', 'Short bio.')
            ->assertJsonPath('data.toc.0.id', 'spring')->assertJsonPath('data.read_minutes', 1)->assertJsonPath('data.excerpt', 'When to go.');
        $this->getJson('/api/posts/draft')->assertNotFound();
        $this->assertSame(['best-time'], $this->getJson('/api/posts')->json('data'));
    }

    public function test_authors_screen_and_the_post_form_with_author_choice_and_live_link(): void
    {
        $this->actingAs(\App\Models\User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');
        $author = Author::create(['name' => 'Sujan Khatry', 'slug' => 'sujan-khatry', 'bio' => 'Bio.', 'is_active' => true]);
        $post = Post::create(['title' => 'A post', 'slug' => 'a-post', 'status' => 'draft']);

        \Livewire\Livewire::test(\App\Filament\Resources\Authors\Pages\ManageAuthors::class)->assertSuccessful()->assertCanSeeTableRecords([$author]);
        \Livewire\Livewire::test(\App\Filament\Resources\Posts\Pages\EditPost::class, ['record' => $post->id])->assertSuccessful()
            ->assertSee('Live link')->assertSee('/a-post/')
            ->assertSeeHtml('fi-fo-rich-editor-sticky-toolbar')   // the editor toolbar stays in view while scrolling
            ->assertSeeHtml('attachCuratorMedia')                  // the photo button that opens the media library
            ->assertSeeHtml('clearFormatting')->assertSeeHtml('horizontalRule')->assertSeeHtml('alignCenter')
            ->fillForm(['author_id' => $author->id])->call('save')->assertHasNoFormErrors();
        $this->assertSame($author->id, $post->fresh()->author_id);
    }

    public function test_blog_landing_page_lists_categories_with_posts_and_published_posts_only(): void
    {
        $page = \App\Models\Page::where('slug', 'blog')->firstOrFail();   // made by a migration
        $general = \App\Models\PostCategory::where('slug', 'general')->firstOrFail();   // the old site's categories are made by a migration
        $general->update(['has_page' => true]);   // the chips of the blog are the categories that have a page
        \App\Models\PostCategory::create(['name' => 'Empty', 'slug' => 'empty', 'has_page' => true]);
        Post::create(['title' => 'One', 'slug' => 'one', 'status' => 'published', 'published_at' => now()->subDay(), 'post_category_id' => $general->id, 'excerpt' => 'Ex', 'body' => '<p>word</p>']);
        Post::create(['title' => 'Draft', 'slug' => 'draft', 'status' => 'draft']);

        $d = $this->getJson('/api/pages/blog')->assertOk()->assertJsonPath('data.template', 'blog')->assertJsonPath('data.content.heading', 'Blog from the Himalayas')->json('data.data');
        $this->assertSame(['General'], array_column($d['categories'], 'name'));
        $this->assertSame(['One'], array_column($d['posts'], 'title'));
        $this->assertSame(1, $d['posts'][0]['read_minutes']);
        $this->assertNull($d['banner']);
    }

    public function test_about_us_page_has_its_template_texts_and_people(): void
    {
        // the wording shipped with the app (the page row of an older test database may hold an earlier version)
        \App\Models\Page::where('slug', 'about-us')->firstOrFail()->update(['sections' => require database_path('data/about_us_sections.php')]);
        $d = $this->getJson('/api/pages/about-us')->assertOk()->assertJsonPath('data.template', 'about')->assertJsonPath('data.content.heading', 'About Ace the Himalaya')->json('data');
        $this->assertSame(['19+', '97.4%', '30,000+', 'Top 1%'], array_column($d['content']['stats'], 'value'));
        $this->assertArrayNotHasKey('leaders', $d['data']);   // the people section names nobody; it links to the team page
        $this->assertSame('/team/', $d['content']['people_button_url']);
        $this->assertStringNotContainsString('Prem', $d['content']['people_text']);
        // "Why choose Ace" is not kept on the About page: it shows the points of the home page section
        $this->assertArrayNotHasKey('why', $d['content']);
        \App\Models\HomepageSection::updateOrCreate(['type' => 'why_ace'], ['sort' => 1, 'is_active' => true, 'data' => ['heading' => 'Why choose Ace', 'points' => [['title' => 'Local experts', 'icon' => 'mountain', 'text' => 'x'], ['title' => 'Safety', 'icon' => 'shield', 'text' => 'y']]]]);
        $why = $this->getJson('/api/pages/about-us')->json('data.data.why');
        $this->assertSame(['Local experts', 'Safety'], array_column($why['points'], 'title'));
        $this->assertSame('Why choose Ace', $why['heading']);
    }

    public function test_about_us_page_form_renders_in_the_admin(): void
    {
        $this->actingAs(\App\Models\User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');
        $page = \App\Models\Page::where('slug', 'about-us')->firstOrFail();
        \Livewire\Livewire::test(\App\Filament\Resources\Pages\Pages\EditPage::class, ['record' => $page->id])->assertSuccessful()->assertSee('Numbers')->assertSee('Our people');
    }

    public function test_saving_a_trip_with_many_departures_only_writes_what_changed(): void
    {
        $dest = \App\Models\Destination::create(['name' => 'Nepal', 'slug' => 'nepal']);
        $trip = \App\Models\Trip::create(['title' => 'Many', 'slug' => 'many', 'destination_id' => $dest->id, 'duration_days' => 5, 'group_departures' => true]);
        $starts = collect(range(1, 120))->map(fn ($i) => now()->addDays($i + 1)->toDateString())->all();
        \App\Support\DepartureSync::apply($trip, $starts, []);

        \Illuminate\Support\Facades\DB::enableQueryLog();
        \App\Support\DepartureSync::apply($trip->fresh(), $starts, [$starts[3] => ['price' => 1500]]);
        $writes = collect(\Illuminate\Support\Facades\DB::getQueryLog())->filter(fn ($q) => str_starts_with(strtolower($q['query']), 'update'))->count();
        $this->assertSame(1, $writes);   // only the edited departure was updated, not all 120
    }
}
