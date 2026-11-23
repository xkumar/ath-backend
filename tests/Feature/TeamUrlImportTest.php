<?php

namespace Tests\Feature;

use App\Filament\Resources\TeamMembers\Pages\EditTeamMember;
use App\Filament\Resources\TeamMembers\Pages\ListTeamMembers;
use App\Models\Review;
use App\Models\Setting;
use App\Models\TeamMember;
use App\Models\User;
use App\Models\VideoReview;
use App\Support\TeamImport\TeamExtractor;
use App\Support\TeamImport\TeamImporter;
use App\Support\TeamImport\TeamUrlImport;
use Awcodes\Curator\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** "Import from current site" for the team: tests/Fixtures/old-site/team holds real pages of the old site. */
class TeamUrlImportTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = ['prem-k-khatry', 'arjun-tamang', 'aamod-nepal', 'anjali-tandukar', 'kishor-neupane', 'pemba-kittar-sherpa'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        \App\Support\MediaImporter::reset();
        $this->fakeSite();
    }

    private function url(string $slug): string
    {
        return "https://www.acethehimalaya.com/team/{$slug}/";
    }

    private function fakeSite(): void
    {
        $map = [];
        foreach (self::PAGES as $slug) {
            $map[$this->url($slug)] = Http::response(file_get_contents(base_path("tests/Fixtures/old-site/team/{$slug}.html")), 200, ['Content-Type' => 'text/html']);
        }
        $map['*acethehimalaya.com/wp-content/*'] = function (Request $r) {
            $im = imagecreatetruecolor(8, 8);
            $c = crc32($r->url());
            imagefill($im, 0, 0, imagecolorallocate($im, $c & 255, ($c >> 8) & 255, ($c >> 16) & 255));
            ob_start();
            imagepng($im);

            return Http::response(ob_get_clean(), 200);
        };
        $map['*'] = Http::response('', 404);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake($map);
    }

    private function import(string $slug, array $categories = []): TeamMember
    {
        return (new TeamUrlImport)->run($this->url($slug), $categories);
    }

    public function test_a_member_is_imported_hidden_with_biography_photo_and_seo(): void
    {
        $m = $this->import('prem-k-khatry', ['founder']);

        $this->assertFalse($m->is_active, 'not shown until it is switched on');
        $this->assertSame('Prem K. Khatry', $m->name);
        $this->assertSame('prem-k-khatry', $m->slug);
        $this->assertSame('Founder, CEO & Managing Director', $m->designation);
        $this->assertSame(['founder'], $m->categories);
        $this->assertSame($this->url('prem-k-khatry'), $m->imported_from);
        $this->assertNotNull($m->photo_media_id);
        $this->assertNotNull($m->seo['title']);

        // the first paragraph is the intro, the rest (headings included) is More info
        $this->assertStringStartsWith('<p>Prem K. Khatry, the Founder', $m->intro);
        $this->assertSame(1, substr_count($m->intro, '<p>'));
        $this->assertStringContainsString('<h2>Social initiative</h2>', $m->more_info);
        $this->assertStringContainsString('<h3>Some Words by Prem</h3>', $m->more_info);
        $this->assertStringNotContainsString('acethehimalaya.com', $m->intro.$m->more_info);
        $this->assertMatchesRegularExpression('~<a href="https://www\.sambhavnepal\.org/" rel="noopener">Sambhav Nepal</a>~', $m->more_info);
        $this->assertDoesNotMatchRegularExpression('~\sclass=|\sstyle=|<span|<div~', $m->intro.$m->more_info);
        $this->assertNotNull($m->import_report);
        $this->assertStringContainsString('Founder', implode(' ', $m->import_report['check']));
    }

    public function test_certificates_and_photo_galleries_are_imported(): void
    {
        $arjun = $this->import('arjun-tamang');
        $this->assertCount(2, $arjun->certificates);
        $this->assertSame(['Arjun Tamang License', 'Keep First Aid Training'], array_column($arjun->certificates, 'title'));   // made from the file names
        $this->assertNull($arjun->certificates[0]['awarding_body']);
        $this->assertNotNull($arjun->certificates[0]['media_id']);
        $this->assertNull($arjun->galleries);
        $this->assertStringContainsString('awarding body is empty', implode(' ', $arjun->import_report['check']));

        $pemba = $this->import('pemba-kittar-sherpa');
        $this->assertSame('Pemba in Action', $pemba->galleries[0]['title']);   // the section's own heading
        $this->assertCount(9, $pemba->galleries[0]['photo_ids']);
        $this->assertCount(5, $pemba->certificates);

        $aamod = $this->import('aamod-nepal');
        $this->assertSame('Photo Gallery', $aamod->galleries[0]['title']);
        $this->assertGreaterThan(3, count($aamod->galleries[0]['photo_ids']));
        $this->assertNotEmpty($aamod->certificates);
        $this->assertStringContainsString('banner', implode(' ', $aamod->import_report['check']));   // the banner picture is not imported
        $this->assertSame(count($aamod->galleries[0]['photo_ids']), $aamod->import_report['found']['Gallery pictures']);
    }

    public function test_certificate_names_come_from_the_file_names(): void
    {
        $this->assertSame('Ang Phuri Sherpa Trekking License', TeamImporter::titleFromFile('https://www.acethehimalaya.com/wp-content/uploads/2024/09/ang-phuri-sherpa-trekking-license.jpg'));
        $this->assertSame('First Aid Training', TeamImporter::titleFromFile('https://x.test/a/first_aid_training-2.jpg'));
        $this->assertSame('Keep First Aid Training', TeamImporter::titleFromFile('https://x.test/a/KEEP-first-aid-training.14_1.jpg'));
        $this->assertSame('Passport', TeamImporter::titleFromFile('https://x.test/a/passport-300x200.jpg'));
        $this->assertSame('Certificate', TeamImporter::titleFromFile('https://x.test/a/.jpg'));
    }

    public function test_a_page_with_little_on_it_leaves_the_rest_empty(): void
    {
        $m = $this->import('anjali-tandukar');

        $this->assertSame('Content Writer', $m->designation);
        $this->assertNull($m->galleries);
        $this->assertNull($m->certificates);
        $this->assertNull($m->categories);
        $this->assertContains('Certificates', $m->import_report['empty']);
        $this->assertStringContainsString('No category', implode(' ', $m->import_report['check']));
    }

    public function test_pictures_in_the_library_are_not_downloaded_again(): void
    {
        $first = $this->import('pemba-kittar-sherpa');
        $media = Media::count();
        $this->assertGreaterThan(10, Http::recorded(fn (Request $r) => str_contains($r->url(), 'wp-content'))->count());

        $first->forceDelete();
        $this->fakeSite();
        \App\Support\MediaImporter::reset();
        $second = $this->import('pemba-kittar-sherpa');

        $this->assertSame(0, Http::recorded(fn (Request $r) => str_contains($r->url(), 'wp-content'))->count());
        $this->assertSame($media, Media::count());
        $this->assertSame(0, $second->import_report['images']['new']);
        $this->assertSame($first->photo_media_id, $second->photo_media_id);
    }

    public function test_reviews_that_were_tagged_to_the_person_come_back(): void
    {
        $review = Review::create(['name' => 'R', 'rating' => 5, 'body' => 'x', 'source' => 'tripadvisor']);
        $video = VideoReview::create(['title' => 'V', 'youtube_url' => 'https://www.youtube.com/watch?v=abcdefghijk', 'sort' => 0]);
        Setting::updateOrCreate(['key' => 'team_links_backup'], ['value' => ['arjun-tamang' => ['reviews' => [$review->id, 99999], 'videos' => [$video->id]]]]);

        $m = $this->import('arjun-tamang');

        $this->assertSame([$review->id], $m->reviews->pluck('id')->all());
        $this->assertSame([$video->id], $m->videoReviews->pluck('id')->all());
        $this->assertStringContainsString('Linked again: 1 review(s) and 1 video review(s)', implode(' ', $m->import_report['check']));
        $this->assertSame([], $this->import('kishor-neupane')->reviews->all());
    }

    public function test_a_member_that_exists_is_refused_and_a_deleted_one_is_replaced(): void
    {
        $m = $this->import('arjun-tamang');
        $m->update(['designation' => 'My own words']);

        try {
            $this->import('arjun-tamang');
            $this->fail('should be refused');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('already on the new site', $e->getMessage());
        }
        $this->assertSame('My own words', $m->fresh()->designation);

        $m->delete();
        $again = $this->import('arjun-tamang');
        $this->assertNotSame($m->id, $again->id);
        $this->assertSame(1, TeamMember::withTrashed()->count());
    }

    public function test_only_team_member_pages_of_the_current_site_are_accepted(): void
    {
        foreach (['https://example.com/team/a/', 'https://www.acethehimalaya.com.evil.com/team/a/', 'https://www.acethehimalaya.com/team/', 'https://www.acethehimalaya.com/trip/a/', 'https://www.acethehimalaya.com/team/a/b/', 'ftp://www.acethehimalaya.com/team/a/', 'not a url'] as $bad) {
            try {
                TeamExtractor::normalizeUrl($bad);
                $this->fail("{$bad} should be refused");
            } catch (\RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame($this->url('a-b'), TeamExtractor::normalizeUrl(' http://acethehimalaya.com/team/A-B?x=1 '));
    }

    public function test_a_missing_page_and_a_page_that_is_not_a_member_give_clear_messages(): void
    {
        try {
            $this->import('no-such-person');
            $this->fail();
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('not found', $e->getMessage());
        }
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*' => Http::response('<html><body><h1>Hello</h1></body></html>', 200)]);
        try {
            $this->import('somebody');
            $this->fail();
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('does not look like a team member page', $e->getMessage());
        }
        $this->assertSame(0, TeamMember::count());
    }

    public function test_the_import_button_creates_the_member_and_the_review_can_be_closed(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');

        Livewire::test(ListTeamMembers::class)
            ->callAction('import-from-site', ['url' => $this->url('arjun-tamang'), 'categories' => ['trekking-guide']])
            ->assertHasNoActionErrors()->assertRedirect();

        $m = TeamMember::firstOrFail();
        $this->assertFalse($m->is_active);
        $this->assertSame(['trekking-guide'], $m->categories);

        Livewire::test(ListTeamMembers::class)->callAction('import-from-site', ['url' => $this->url('arjun-tamang')])->assertNotified('The team member was not imported');
        $this->assertSame(1, TeamMember::count());
        Livewire::test(ListTeamMembers::class)->filterTable('to_review')->assertCanSeeTableRecords([$m]);

        $page = Livewire::test(EditTeamMember::class, ['record' => $m->id]);
        $page->assertSuccessful()->assertActionVisible('import-review');
        $html = view('filament.team-import-report', ['report' => $m->import_report, 'member' => $m])->render();
        $this->assertStringContainsString('Check these', $html);
        $this->assertStringContainsString('hidden', $html);
        $page->mountAction('import-review')->callMountedAction();
        $this->assertNull($m->fresh()->import_report);
    }
}
