<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\TeamMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeamMemberTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_active_members_and_returns_a_full_profile(): void
    {
        TeamMember::create(['name' => 'Raj', 'slug' => 'raj', 'designation' => 'Trekking Guide', 'categories' => ['trekking-guide', 'tour-guide'], 'chips' => [['text' => 'English', 'icon' => 'chip-language']], 'intro' => '<ul><li>a</li></ul>', 'has_video' => true, 'video_code' => 'abc123', 'certificates' => [['title' => 'Licence', 'awarding_body' => 'MoT']], 'is_active' => true]);
        TeamMember::create(['name' => 'Hidden', 'slug' => 'hidden', 'is_active' => false]);

        $this->getJson('/api/team')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.categories.1', 'tour-guide');
        $this->getJson('/api/team/raj')->assertOk()->assertJsonPath('data.chips.0.icon', 'chip-language')->assertJsonPath('data.certificates.0.awarding_body', 'MoT')->assertJsonPath('data.video_code', 'abc123');
        $this->getJson('/api/team/hidden')->assertNotFound();
        $this->assertNotNull(Page::where('slug', 'team')->first());
        $this->getJson('/api/pages/team')->assertOk()->assertJsonCount(1, 'data.data.members');
    }

    public function test_admin_form_has_video_toggle_galleries_and_chip_table(): void
    {
        $user = \App\Models\User::factory()->create();
        $this->actingAs($user);
        \Filament\Facades\Filament::setCurrentPanel('admin');
        $m = TeamMember::create(['name' => 'Raj', 'slug' => 'raj', 'chips' => [['text' => 'English', 'icon' => 'chip-language']], 'galleries' => [['title' => 'Photos', 'photo_ids' => []]], 'is_active' => true]);

        \Livewire\Livewire::test(\App\Filament\Resources\TeamMembers\Pages\EditTeamMember::class, ['record' => $m->getRouteKey()])
            ->assertFormFieldExists('has_video')->assertFormFieldIsHidden('video_code')
            ->fillForm(['has_video' => true])->assertFormFieldIsVisible('video_code')
            ->fillForm(['video_code' => 'abc123'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('abc123', $m->fresh()->video_code);
    }

    public function test_reviews_and_video_reviews_can_be_assigned_to_several_guides(): void
    {
        $a = TeamMember::create(['name' => 'A', 'slug' => 'a', 'is_active' => true]);
        $b = TeamMember::create(['name' => 'B', 'slug' => 'b', 'is_active' => true]);
        $r = \App\Models\Review::create(['name' => 'Jo', 'country' => 'UK', 'rating' => 5, 'body' => 'Great guide']);
        $v = \App\Models\VideoReview::create(['title' => 'Thanks', 'youtube_url' => 'https://www.youtube.com/watch?v=abcdef12345']);
        $r->teamMembers()->sync([$a->id, $b->id]);
        $v->teamMembers()->sync([$a->id, $b->id]);

        foreach (['a', 'b'] as $slug) {
            $this->getJson("/api/team/$slug")->assertOk()->assertJsonPath('data.reviews.0.name', 'Jo')->assertJsonPath('data.video_reviews.0.code', 'abcdef12345');
        }

        $user = \App\Models\User::factory()->create();
        $this->actingAs($user);
        \Filament\Facades\Filament::setCurrentPanel('admin');
        \Livewire\Livewire::test(\App\Filament\Resources\Reviews\Pages\ManageReviews::class)->mountTableAction('edit', $r)->assertSchemaComponentExists('teamMembers');
        \Livewire\Livewire::test(\App\Filament\Resources\VideoReviews\Pages\ManageVideoReviews::class)->mountTableAction('edit', $v)->assertSchemaComponentExists('teamMembers');
    }

    public function test_representative_contact_comes_from_the_chosen_ace_expert(): void
    {
        \App\Models\Setting::create(['key' => 'ace_experts', 'value' => [['name' => 'Kathy', 'phone' => '877 306 0650', 'phone_country' => 'US', 'whatsapp' => true]]]);
        TeamMember::create(['name' => 'Kathy Kramer', 'slug' => 'kay', 'categories' => ['representatives'], 'is_active' => true, 'contact' => ['expert' => 'Kathy']]);
        TeamMember::create(['name' => 'No Expert', 'slug' => 'none', 'categories' => ['representatives'], 'is_active' => true]);

        $this->getJson('/api/team/kay')->assertOk()->assertJsonPath('data.contact.title', 'Contact Kathy')
            ->assertJsonPath('data.contact.rows.0.label', 'WhatsApp')->assertJsonPath('data.contact.rows.1.url', 'tel:+18773060650');
        $this->getJson('/api/team/none')->assertOk()->assertJsonPath('data.contact', null);
    }

    public function test_led_trips_keep_the_chosen_order_and_the_list_follows_the_backend_order(): void
    {
        $dest = \App\Models\Destination::create(['name' => 'Nepal', 'slug' => 'nepal']);
        $mk = fn ($slug, $status = 'published') => \App\Models\Trip::create(['title' => strtoupper($slug), 'slug' => $slug, 'destination_id' => $dest->id, 'duration_days' => 5, 'status' => $status]);
        $t1 = $mk('one');
        $t2 = $mk('two');
        $draft = $mk('three', 'draft');
        TeamMember::create(['name' => 'Zed', 'slug' => 'zed', 'sort' => 1, 'is_active' => true, 'led_trip_ids' => [$t2->id, $draft->id, $t1->id]]);
        TeamMember::create(['name' => 'Abe', 'slug' => 'abe', 'sort' => 2, 'is_active' => true]);

        $this->assertSame([$t2->slug, $t1->slug], collect($this->getJson('/api/team/zed')->assertOk()->json('data.trips'))->pluck('slug')->all());
        $this->assertSame(['zed', 'abe'], collect($this->getJson('/api/team')->json('data'))->pluck('slug')->all());
    }

    public function test_gallery_photos_are_one_list_of_ids_in_the_chosen_order(): void
    {
        $mk = fn ($n) => \Awcodes\Curator\Models\Media::create(['disk' => 'public', 'directory' => 'x', 'visibility' => 'public', 'name' => $n, 'path' => "x/$n.webp", 'ext' => 'webp', 'type' => 'image/webp', 'size' => 1, 'width' => 600, 'height' => 400, 'alt' => $n]);
        [$a, $b, $c] = [$mk('a'), $mk('b'), $mk('c')];
        TeamMember::create(['name' => 'Gal', 'slug' => 'gal', 'is_active' => true, 'galleries' => [['title' => 'Trek', 'photo_ids' => [$c->id, $a->id, $b->id]], ['title' => 'Old style', 'photos' => [['media_id' => $b->id]]]]]);

        $g = $this->getJson('/api/team/gal')->assertOk()->json('data.galleries');
        $this->assertSame(['c', 'a', 'b'], array_map(fn ($p) => $p['alt'], $g[0]['photos']));
        $this->assertSame(['b'], array_map(fn ($p) => $p['alt'], $g[1]['photos']));
    }
}
