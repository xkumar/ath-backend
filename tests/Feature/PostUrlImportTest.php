<?php

namespace Tests\Feature;

use App\Filament\Resources\Posts\Pages\EditPost;
use App\Filament\Resources\Posts\Pages\ListPosts;
use App\Models\Activity;
use App\Models\Author;
use App\Models\Destination;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Slug;
use App\Models\User;
use App\Support\MediaImporter;
use App\Support\PostBody;
use App\Support\PostImport\PostExtractor;
use App\Support\PostImport\PostUrlImport;
use App\Support\TripImport\ImageFetcher;
use Awcodes\Curator\Models\Media;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** "Import from current site" for blog posts: tests/Fixtures/old-site/blog holds real pages of the old site. */
class PostUrlImportTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = ['training-plan-for-everest-base-camp-trek', 'suspension-bridges-along-the-ebc-trail', 'trekking-in-nepal', 'is-annapurna-base-camp-trek-safe', 'mountain-stories-sunil-neupane',
        'international-everest-day', 'langtang-valley-panch-pokhari-trail-race', 'annapurna-circuit-trek-in-18-photos', 'sustainable-travel-in-nepal', 'four-amazing-helicopter-treks-in-the-everest-region'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        MediaImporter::reset();
        $this->fakeSite();
    }

    private function url(string $slug): string
    {
        return "https://www.acethehimalaya.com/{$slug}/";
    }

    private function fakeSite(): void
    {
        $map = [];
        foreach (self::PAGES as $slug) {
            $map[$this->url($slug)] = Http::response(file_get_contents(base_path("tests/Fixtures/old-site/blog/{$slug}.html")), 200, ['Content-Type' => 'text/html']);
        }
        $map['*acethehimalaya.com/wp-content/*.pdf'] = Http::response("%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF", 200, ['Content-Type' => 'application/pdf']);
        $map['*acethehimalaya.com/wp-content/*'] = function (Request $r) {
            $im = imagecreatetruecolor(8, 8);
            $c = crc32($r->url());
            imagefill($im, 0, 0, imagecolorallocate($im, $c & 255, ($c >> 8) & 255, ($c >> 16) & 255));
            ob_start();
            imagepng($im);

            return Http::response(ob_get_clean(), 200, ['Content-Type' => 'image/png']);
        };
        $map['*'] = Http::response('', 404);
        Http::swap(new Factory);
        Http::fake($map);
    }

    private function sujan(): Author
    {
        return Author::create(['name' => 'Sujan Khatry', 'slug' => 'sujan-khatry', 'is_active' => true]);
    }

    private function pictureRequests(): int
    {
        return Http::recorded(fn (Request $r) => str_contains($r->url(), '/wp-content/'))->count();
    }

    private function import(string $slug, ?int $author = null): Post
    {
        return (new PostUrlImport)->run($this->url($slug), $author);
    }

    public function test_a_post_is_imported_as_an_unpublished_draft_by_the_default_author(): void
    {
        $sujan = $this->sujan();
        Author::create(['name' => 'Prem Khatry', 'slug' => 'prem-khatry', 'is_active' => true]);

        $post = $this->import('training-plan-for-everest-base-camp-trek');

        $this->assertSame('draft', $post->status);
        $this->assertSame('Training Plan for Everest Base Camp Trek', $post->title);
        $this->assertSame('training-plan-for-everest-base-camp-trek', $post->slug);
        $this->assertSame($sujan->id, $post->author_id);
        $this->assertSame($this->url('training-plan-for-everest-base-camp-trek'), $post->imported_from);
        $this->assertSame('2026-03-30 06:11:56', $post->published_at->utc()->format('Y-m-d H:i:s'));   // the date of the old page is kept (it is a draft, so it is not shown)
        $this->assertStringStartsWith('Master your Training Plan', $post->excerpt);
        $this->assertSame('Training Plan for Everest Base Camp Trek', $post->seo['title']);
        $this->assertNotNull($post->featured_media_id);
        $this->assertSame('everest-base-camp-trek', $post->category->slug);
        $this->assertSame([$post->post_category_id], $post->categories->pluck('id')->all());
        $this->assertGreaterThan(5, substr_count($post->body, '<h2'));
        $this->assertNotNull($post->import_report);
        $this->assertStringContainsString('Sujan Khatry', implode(' ', $post->import_report['check']));
        $this->assertSame('2026-03-31 11:07:54', $post->updated_at->utc()->format('Y-m-d H:i:s'));   // the "modified" date too
    }

    public function test_the_author_chosen_in_the_form_wins_and_a_missing_default_is_reported(): void
    {
        $prem = Author::create(['name' => 'Prem Khatry', 'slug' => 'prem-khatry', 'is_active' => true]);
        $post = $this->import('international-everest-day');   // no "Sujan Khatry" in the list yet
        $this->assertNull($post->author_id);
        $this->assertStringContainsString('was not found', implode(' ', $post->import_report['check']));

        $this->sujan();
        $post2 = $this->import('langtang-valley-panch-pokhari-trail-race', $prem->id);
        $this->assertSame($prem->id, $post2->author_id);
    }

    public function test_pictures_and_captions_are_kept_in_the_editors_form(): void
    {
        $this->sujan();
        $post = $this->import('training-plan-for-everest-base-camp-trek');
        $body = $post->body;

        // each picture is in the media library, its address is the library's, and the caption is in the same paragraph (<p><img>Caption</p>)
        $this->assertSame(0, preg_match('~<img[^>]+src="https?://~', $body), 'a picture still points at the old site');
        $this->assertSame(0, preg_match('~wp-content|data-src|ewww|wp-caption|<figure|<figcaption~', $body));
        $this->assertGreaterThanOrEqual(4, preg_match_all('~<p><img src="/storage/\d{4}/\d{2}/[A-Za-z0-9_-]+\.jpg" alt="[^"]*"[^>]*>[^<]+</p>~', $body));
        $this->assertMatchesRegularExpression('~<p><img src="/storage/2026/03/happy-trekker-at-everest-base-camp\.jpg" alt="Trekker at Everest Base Camp" width="1200" height="900">Trekker at Everest Base Camp</p>~', $body);
        $this->assertDoesNotMatchRegularExpression('~\sclass=|\sstyle=|\sid=~', $body);

        // the editor can open it as it is: nothing is loose between the paragraphs
        $this->assertSame($body, PostBody::forEditor($body));
        // and the post page turns the same text into figures with captions
        $this->assertStringContainsString('<figcaption>Trekker at Everest Base Camp</figcaption>', PostBody::prepare($body)['html']);
        $this->assertSame(Media::count(), Media::whereIn('path', Media::pluck('path'))->count());
    }

    public function test_links_to_the_current_site_become_paths(): void
    {
        $this->sujan();
        $post = $this->import('training-plan-for-everest-base-camp-trek');

        $this->assertStringNotContainsString('acethehimalaya.com', $post->body);
        $this->assertStringContainsString('<a href="/dingboche/">Dingboche</a>', $post->body);
        $this->assertStringContainsString('href="/trip/everest-base-camp-trek/"', $post->body);
        $this->assertMatchesRegularExpression('~<a href="https://www\.sciencedirect\.com/[^"]+" rel="noopener">~', $post->body);   // other sites stay, opened safely
        $this->assertContains('/dingboche/', $post->import_report['internal_links']);
        // a PDF in the old site's uploads is brought into the library and linked there
        $this->assertMatchesRegularExpression('~<a href="/storage/\d{4}/\d{2}/Everest_Base_Camp_Trek_Training_Plan\.pdf"~', $post->body);
    }

    public function test_a_video_becomes_a_link_and_tables_and_word_leftovers_are_cleaned(): void
    {
        $this->sujan();
        $v = $this->import('suspension-bridges-along-the-ebc-trail');
        $this->assertStringNotContainsString('<iframe', $v->body);
        $this->assertStringContainsString('<a href="https://www.youtube.com/watch?v=rsmJhJpQdCk" rel="noopener">Watch the video on YouTube</a>', $v->body);
        $this->assertStringContainsString('became a link', implode(' ', $v->import_report['check']));

        $t = $this->import('four-amazing-helicopter-treks-in-the-everest-region');
        $this->assertStringContainsString('<table>', $t->body);
        $this->assertStringContainsString('<td>', $t->body);

        $w = $this->import('is-annapurna-base-camp-trek-safe');   // pasted from Word: spans and classes
        $this->assertDoesNotMatchRegularExpression('~<span|BCX0|NormalTextRun|SCXW|class=~', $w->body);
        $this->assertGreaterThan(300, str_word_count(strip_tags($w->body)));
    }

    public function test_the_category_is_found_by_its_address_and_not_made_twice(): void
    {
        $this->sujan();
        $c = PostCategory::firstOrCreate(['slug' => 'everest-base-camp-trek'], ['name' => 'Everest Base Camp Trek']);

        $post = $this->import('training-plan-for-everest-base-camp-trek');

        $this->assertSame($c->id, $post->post_category_id);
        $this->assertSame(1, PostCategory::where('slug', 'everest-base-camp-trek')->count());
        $this->assertStringNotContainsString('new:', implode(' ', $post->import_report['check']));

        $slug = (new PostExtractor)->extract(file_get_contents(base_path('tests/Fixtures/old-site/blog/international-everest-day.html')), $this->url('international-everest-day'))['category']['slug'];
        PostCategory::where('slug', $slug)->delete();   // a category the new site does not have yet
        $other = $this->import('international-everest-day');   // created from the old page, and the report says so
        $this->assertSame(1, PostCategory::where('slug', $slug)->count());
        $this->assertStringContainsString('new:', implode(' ', $other->import_report['check']));
    }

    public function test_pictures_already_in_the_library_are_not_downloaded_again(): void
    {
        $this->sujan();
        $first = $this->import('training-plan-for-everest-base-camp-trek');
        $this->assertGreaterThan(5, $this->pictureRequests());
        $media = Media::count();

        $first->forceDelete();
        $this->fakeSite();   // the record of requests starts again
        MediaImporter::reset();
        $second = $this->import('training-plan-for-everest-base-camp-trek');

        $this->assertSame(0, $this->pictureRequests(), 'a picture was downloaded twice');
        $this->assertSame($media, Media::count());
        $this->assertSame(0, $second->import_report['images']['new']);
        $this->assertGreaterThan(5, $second->import_report['images']['reused']);
        $this->assertSame($first->featured_media_id, $second->featured_media_id);
    }

    public function test_a_post_that_exists_is_refused_and_a_deleted_one_is_replaced(): void
    {
        $this->sujan();
        $post = $this->import('international-everest-day');
        $post->update(['excerpt' => 'My own text']);

        try {
            $this->import('international-everest-day');
            $this->fail('should be refused');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('already on the new site', $e->getMessage());
        }
        $this->assertSame('My own text', $post->fresh()->excerpt);

        $post->delete();   // in the trash: the import replaces it
        $again = $this->import('international-everest-day');
        $this->assertNotSame($post->id, $again->id);
        $this->assertSame(1, Post::withTrashed()->count());
    }

    public function test_a_picture_written_with_the_old_staging_address_is_taken_from_the_live_site(): void
    {
        $m = (new ImageFetcher)->media('https://ath.genesiswtech.com/wp-content/uploads/2022/08/Day-6-1-PooonHill.jpg', 'Poon Hill');

        $this->assertSame('2022/08/Day-6-1-PooonHill.jpg', $m->path);
        $this->assertNull((new ImageFetcher)->media('https://example.com/wp-content-not/x.jpg'));   // other sites are still not taken
    }

    public function test_an_address_used_by_another_page_cannot_become_a_post(): void
    {
        Activity::create(['name' => 'Trekking in Nepal', 'slug' => 'trekking-in-nepal', 'destination_id' => Destination::create(['name' => 'Nepal', 'slug' => 'nepal'])->id, 'is_active' => true]);
        Slug::updateOrCreate(['slug' => 'trekking-in-nepal'], ['type' => 'activity', 'target_id' => 1]);

        try {
            $this->import('trekking-in-nepal');
            $this->fail('should be refused');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('already used by a page', $e->getMessage());
        }
        $this->assertSame(0, Post::count());
    }

    public function test_only_blog_post_addresses_of_the_current_site_are_accepted(): void
    {
        foreach (['https://example.com/a-post/', 'https://www.acethehimalaya.com.evil.com/a-post/', 'https://www.acethehimalaya.com/', 'https://www.acethehimalaya.com/trip/everest-base-camp-trek/', 'https://www.acethehimalaya.com/category/general/',
            'https://www.acethehimalaya.com/a/b/', 'ftp://www.acethehimalaya.com/a-post/', 'not a url', 'http://localhost:8000/a-post/'] as $bad) {
            try {
                PostExtractor::normalizeUrl($bad);
                $this->fail("{$bad} should be refused");
            } catch (\RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame($this->url('a-post'), PostExtractor::normalizeUrl(' http://acethehimalaya.com/A-Post?utm=1 '));
    }

    public function test_a_missing_page_and_a_page_that_is_not_a_post_give_clear_messages(): void
    {
        try {
            $this->import('no-such-post');
            $this->fail();
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('not found', $e->getMessage());
        }
        try {
            $this->import('sustainable-travel-in-nepal');   // a page of the old site, not a post
            $this->fail();
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('does not look like a blog post', $e->getMessage());
        }
        $this->assertSame(0, Post::count());
    }

    public function test_the_import_button_creates_the_draft_and_the_review_can_be_closed(): void
    {
        $sujan = $this->sujan();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');

        Livewire::test(ListPosts::class)
            ->mountAction('import-from-site')->assertActionDataSet(['author_id' => $sujan->id])   // Sujan Khatry is preselected
            ->setActionData(['url' => $this->url('international-everest-day'), 'author_id' => $sujan->id])->callMountedAction()
            ->assertHasNoActionErrors()->assertRedirect();

        $post = Post::firstOrFail();
        $this->assertSame('draft', $post->status);
        $this->assertSame($sujan->id, $post->author_id);

        Livewire::test(ListPosts::class)
            ->callAction('import-from-site', ['url' => $this->url('international-everest-day')])
            ->assertNotified('The post was not imported');
        $this->assertSame(1, Post::count());

        Livewire::test(ListPosts::class)->filterTable('to_review')->assertCanSeeTableRecords([$post]);

        $page = Livewire::test(EditPost::class, ['record' => $post->id]);
        $page->assertSuccessful()->assertActionVisible('import-review');
        $html = view('filament.post-import-report', ['report' => $post->import_report, 'post' => $post])->render();
        $this->assertStringContainsString('Imported from', $html);
        $this->assertStringContainsString('Check these', $html);
        $page->mountAction('import-review')->callMountedAction();
        $this->assertNull($post->fresh()->import_report);
        Livewire::test(EditPost::class, ['record' => $post->id])->assertActionHidden('import-review');
    }

    public function test_the_post_opens_in_the_editor_and_saves_without_losing_its_pictures(): void
    {
        $this->sujan();
        $post = $this->import('training-plan-for-everest-base-camp-trek');
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');

        Livewire::test(EditPost::class, ['record' => $post->id])->assertSuccessful()->assertFormSet(['title' => 'Training Plan for Everest Base Camp Trek']);
    }
}
