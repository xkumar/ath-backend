<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Redirect;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryPageTest extends TestCase
{
    use RefreshDatabase;

    private function article(PostCategory $c, string $slug, string $status = 'published'): Post
    {
        return Post::create(['title' => strtoupper($slug), 'slug' => $slug, 'body' => '<p>Text</p>', 'status' => $status, 'published_at' => now()->subDay(), 'post_category_id' => $c->id]);
    }

    public function test_the_old_wordpress_categories_exist_and_only_the_chosen_ones_have_a_page(): void
    {
        $this->assertGreaterThanOrEqual(16, PostCategory::count());
        $this->assertTrue(PostCategory::where('slug', 'everest-base-camp-trek')->value('has_page'));
        $this->assertFalse((bool) PostCategory::where('slug', 'festival')->value('has_page'));
        $this->getJson('/api/categories')->assertOk()->assertJsonPath('data', ['annapurna-base-camp-trek', 'annapurna-circuit-trek', 'ask-an-expert', 'everest-base-camp-trek', 'kailash-mansarovar-yatra', 'manaslu-circuit-trek']);
    }

    public function test_a_category_without_a_page_is_not_found_by_the_api(): void
    {
        $this->getJson('/api/categories/festival')->assertNotFound();
    }

    public function test_a_category_page_has_its_title_intro_posts_and_the_chips(): void
    {
        $c = PostCategory::where('slug', 'manaslu-circuit-trek')->firstOrFail();
        $c->update(['title' => 'Manaslu guides', 'seo' => ['title' => 'Manaslu | Blog']]);
        $this->article($c, 'manaslu-permits');
        $this->article($c, 'manaslu-draft', 'draft');

        $d = $this->getJson('/api/categories/manaslu-circuit-trek')->assertOk()->json('data');

        $this->assertSame('Manaslu guides', $d['title']);
        $this->assertSame('Manaslu | Blog', $d['seo']['title']);
        $this->assertSame(['/manaslu-permits/'], array_column($d['posts'], 'url'));
        $this->assertSame(['/category/manaslu-circuit-trek/'], array_column($d['categories'], 'url'));   // the chips of every category that has an article
    }

    public function test_the_title_falls_back_to_the_name_and_the_blog_chips_link_to_the_pages(): void
    {
        $c = PostCategory::where('slug', 'ask-an-expert')->firstOrFail();
        $this->article($c, 'a-question');
        $this->article(PostCategory::where('slug', 'festival')->firstOrFail(), 'a-festival');

        $this->assertSame($c->name, $this->getJson('/api/categories/ask-an-expert')->json('data.title'));
        $chips = $this->getJson('/api/pages/blog')->json('data.data.categories');
        // every category with an article is a chip; the one with a page links to it, the other only filters the blog
        $this->assertSame(['Ask an Expert' => '/category/ask-an-expert/', 'Festival' => null], array_column($chips, 'url', 'name'));
    }

    public function test_the_sitemap_lists_category_pages_that_have_articles_and_are_not_noindex(): void
    {
        $a = PostCategory::where('slug', 'ask-an-expert')->firstOrFail();
        $b = PostCategory::where('slug', 'manaslu-circuit-trek')->firstOrFail();
        $b->update(['seo' => ['noindex' => true]]);
        $this->article($a, 'q1');
        $this->article($b, 'q2');

        $paths = array_column($this->getJson('/api/sitemap')->json('data'), 'path');

        $this->assertContains('/category/ask-an-expert/', $paths);
        $this->assertNotContains('/category/manaslu-circuit-trek/', $paths);
        $this->assertNotContains('/category/festival/', $paths);
    }

    public function test_changing_a_category_address_makes_a_301_from_the_old_one(): void
    {
        $c = PostCategory::where('slug', 'ask-an-expert')->firstOrFail();
        $c->update(['slug' => 'ask-us']);

        $this->assertSame('/category/ask-us/', Redirect::where('from_path', '/category/ask-an-expert/')->value('to_path'));
    }

    public function test_an_article_in_several_categories_is_listed_on_each_category_page(): void
    {
        $main = PostCategory::where('slug', 'everest-base-camp-trek')->firstOrFail();
        $also = PostCategory::where('slug', 'ask-an-expert')->firstOrFail();
        $post = $this->article($main, 'ebc-questions');
        $post->categories()->attach($also->id);
        $this->article($also, 'only-ask');

        $this->assertSame(['/ebc-questions/'], array_column($this->getJson('/api/categories/everest-base-camp-trek')->json('data.posts'), 'url'));
        $ask = array_column($this->getJson('/api/categories/ask-an-expert')->json('data.posts'), 'url');
        sort($ask);
        $this->assertSame(['/ebc-questions/', '/only-ask/'], $ask);
        $this->assertSame(['everest-base-camp-trek', 'ask-an-expert'], array_column($this->getJson('/api/posts/ebc-questions')->json('data.categories'), 'slug'));
    }

    public function test_the_post_editor_has_one_categories_field_and_the_first_choice_is_the_main_category(): void
    {
        $this->actingAs(\App\Models\User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');
        $a = PostCategory::where('slug', 'everest-base-camp-trek')->firstOrFail();
        $b = PostCategory::where('slug', 'ask-an-expert')->firstOrFail();
        $post = Post::create(['title' => 'A post', 'slug' => 'a-post', 'status' => 'draft', 'post_category_id' => $a->id]);

        // an article that only has a main category shows it in the field
        $t = \Livewire\Livewire::test(\App\Filament\Resources\Posts\Pages\EditPost::class, ['record' => $post->id])->assertSuccessful()
            ->assertFormFieldExists('categories')->assertFormFieldDoesNotExist('post_category_id')
            ->assertFormSet(['categories' => [(string) $a->id]]);

        $t->fillForm(['categories' => [$b->id, $a->id]])->call('save')->assertHasNoFormErrors();

        $post->refresh();
        $this->assertSame($b->id, $post->post_category_id);
        $this->assertSame([$b->id, $a->id], $post->categories()->orderBy('post_post_category.id')->pluck('post_categories.id')->all());
    }
}
