<?php

namespace Tests\Feature;

use App\Models\Review;
use App\Models\Trip;
use App\Models\VideoReview;
use App\Support\ReviewCsvImport;
use Awcodes\Curator\Models\Media;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The testimonials export (CSV) replaces the reviews and the video reviews. */
class ReviewCsvImportTest extends TestCase
{
    use RefreshDatabase;

    private const HEAD = ['id', 'Title', 'Content', 'Image URL', 'Review Category', 'trip_name', 'rating_overall', 'country', 'reviewer_name', 'youtube_video_embedded_code', 'Date', 'testimony_name', 'review_star', 'review_trip_title'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        \App\Support\MediaImporter::reset();
        $this->seed(ReferenceDataSeeder::class);
        Http::fake(['*acethehimalaya.com/wp-content/*' => function (Request $r) {
            $im = imagecreatetruecolor(8, 8);
            $c = crc32($r->url());
            imagefill($im, 0, 0, imagecolorallocate($im, $c & 255, ($c >> 8) & 255, ($c >> 16) & 255));
            ob_start();
            imagepng($im);

            return Http::response(ob_get_clean(), 200);
        }, '*' => Http::response('', 404)]);
    }

    /** @param list<array<string, string>> $rows */
    private function csv(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'rev').'.csv';
        $h = fopen($path, 'w');
        fwrite($h, "\xEF\xBB\xBF");
        fputcsv($h, self::HEAD, ',', '"', '');
        foreach ($rows as $r) {
            fputcsv($h, array_map(fn ($k) => $r[$k] ?? '', self::HEAD), ',', '"', '');
        }
        fclose($h);

        return $path;
    }

    private function rows(): array
    {
        return [
            ['id' => '1', 'Title' => 'Great trek', 'Content' => "Line one.\r\n\r\n\r\n\r\nLine <b>two</b> &amp; more &#8217;s", 'Review Category' => 'Trip Advisor', 'reviewer_name' => 'Anna K', 'review_star' => '4', 'Date' => '2022-03-04', 'country' => 'Switzerland', 'trip_name' => 'Langtang Valley Trek - 10 Days'],
            ['id' => '2', 'Title' => 'Old one', 'Content' => 'Very good.', 'testimony_name' => 'Bob', 'rating_overall' => 'Five', 'Date' => '2012-05-06', 'trip_name' => 'general'],           // no category: TripAdvisor
            ['id' => '3', 'Title' => 'Pilot', 'Content' => 'Fine.', 'Review Category' => 'Trust Pilot', 'reviewer_name' => 'Carl', 'review_star' => '3', 'Date' => '1970-01-01'],
            ['id' => '4', 'Title' => 'Goog', 'Content' => 'Nice.', 'Review Category' => 'Google Review', 'reviewer_name' => 'Dee', 'rating_overall' => 'Muenster', 'Date' => '2023-01-01'],
            ['id' => '5', 'Title' => 'Dup', 'Content' => 'Same text.', 'testimony_name' => 'Eve', 'rating_overall' => 'Five', 'Date' => '2015-01-01'],
            ['id' => '6', 'Title' => 'Dup', 'Content' => 'Same  text.', 'testimony_name' => 'Eve', 'rating_overall' => 'Five', 'Date' => '2015-01-01'],   // the same review again
            ['id' => '7', 'Title' => 'Empty', 'Content' => '', 'testimony_name' => 'Fay', 'rating_overall' => 'Five', 'Date' => '2015-01-01'],
            ['id' => '8', 'Title' => 'No name here', 'Content' => 'Anonymous words.', 'Date' => '2020-01-01'],
            ['id' => '9', 'Title' => 'Alice W', 'Content' => 'We saw the guide video.', 'reviewer_name' => 'Alice W', 'Review Category' => 'Video Review', 'youtube_video_embedded_code' => 'dmzJ3Brt8Ss', 'Image URL' => 'https://www.acethehimalaya.com/wp-content/uploads/2022/11/alice.jpg', 'Date' => '2022-11-10'],
            ['id' => '10', 'Title' => 'Second video', 'Content' => 'Written text too', 'reviewer_name' => 'Gus', 'Review Category' => 'Trip Advisor', 'youtube_video_embedded_code' => 'abcdefghijk', 'Image URL' => 'https://www.acethehimalaya.com/wp-content/uploads/2023/01/gus.jpg', 'Date' => '2023-01-05'],
            ['id' => '11', 'Title' => 'Bad code', 'reviewer_name' => 'Hal', 'youtube_video_embedded_code' => 'short', 'Date' => '2023-01-05'],
        ];
    }

    private function trip(string $slug, string $title): Trip
    {
        return Trip::create(['title' => $title, 'slug' => $slug, 'destination_id' => \App\Models\Destination::first()->id, 'duration_days' => 10, 'status' => 'published']);
    }

    public function test_the_plan_reads_the_rows_without_touching_the_database(): void
    {
        $this->trip('langtang-valley-trek', 'Langtang Valley Trek');
        Review::create(['name' => 'Old', 'rating' => 5, 'body' => 'x', 'source' => 'tripadvisor']);

        $plan = (new ReviewCsvImport)->plan(ReviewCsvImport::read($this->csv($this->rows())));
        $r = $plan['report'];

        $this->assertSame(11, $r['rows']);
        $this->assertSame(2, $r['videos']);   // a row with a YouTube code is a video review, even when it also has text and a category
        $this->assertCount(6, $plan['reviews']);   // 8 text rows - one duplicate - one without text
        $this->assertSame(1, $r['duplicates']);
        $this->assertCount(2, $r['skipped']);   // no text, and the bad video code
        $this->assertSame(['tripadvisor' => 4, 'trustpilot' => 1, 'google' => 1], $r['sources']);
        $this->assertSame(['4' => 1], array_count_values(array_column($r['rating_guessed'], null)) ? ['4' => 1] : []);   // the Muenster row
        $this->assertSame(1, $r['no_date']);   // 1970-01-01
        $this->assertSame(1, $r['no_name']);
        $this->assertSame(1, $r['trip_linked']);   // "Langtang Valley Trek - 10 Days" is the trip here
        $this->assertSame(1, Review::count(), 'a plan changes nothing');
    }

    public function test_the_texts_are_cleaned_and_ratings_read(): void
    {
        $plan = (new ReviewCsvImport)->plan(ReviewCsvImport::read($this->csv($this->rows())));
        $by = collect($plan['reviews'])->keyBy('id');

        $this->assertSame("Line one.\n\nLine two & more ’s", $by['1']['body']);
        $this->assertSame(4, $by['1']['rating']);
        $this->assertSame(5, $by['2']['rating']);   // "Five"
        $this->assertSame(3, $by['3']['rating']);
        $this->assertSame(5, $by['4']['rating']);   // unreadable: 5, and listed in the report
        $this->assertNull($by['3']['date']);
        $this->assertSame('2022-03-04', $by['1']['date']);
        $this->assertSame('Traveller', $by['8']['name']);
        $this->assertSame('Switzerland', $by['1']['country']);
        $this->assertSame('tripadvisor', $by['2']['source']);
        $this->assertSame(['2023-01-05', '2022-11-10'], array_column($plan['videos'], 'date'));   // newest first
    }

    public function test_the_reviews_are_replaced_and_the_exped_reviews_kept(): void
    {
        $langtang = $this->trip('langtang-valley-trek', 'Langtang Valley Trek');
        $other = $this->trip('other-trek', 'Other Trek');
        $team = \App\Models\TeamMember::create(['name' => 'Guide G', 'slug' => 'guide-g']);

        $old = Review::create(['name' => 'Anna K', 'title' => 'Great trek', 'rating' => 5, 'body' => 'old text', 'source' => 'tripadvisor']);
        $old->trips()->sync([$other->id]);
        $old->teamMembers()->sync([$team->id]);
        $gone = Review::create(['name' => 'Gone', 'title' => 'x', 'rating' => 5, 'body' => 'x', 'source' => 'google']);
        $exped = Review::create(['name' => 'Exped person', 'title' => 'x', 'rating' => 5, 'body' => 'x', 'source' => 'exped']);
        $video = VideoReview::create(['title' => 'Alice', 'youtube_url' => 'https://www.youtube.com/watch?v=dmzJ3Brt8Ss', 'sort' => 0]);
        $video->trips()->sync([$other->id]);
        VideoReview::create(['title' => 'Removed video', 'youtube_url' => 'https://www.youtube.com/watch?v=zzzzzzzzzzz', 'sort' => 1]);

        $import = new ReviewCsvImport;
        $import->videoTrips = ['abcdefghijk' => ['langtang-valley-trek', 'no-such-trip']];
        $done = $import->run($import->plan(ReviewCsvImport::read($this->csv($this->rows()))));

        $this->assertSame(['reviews' => 2, 'videos' => 2], $done['removed']);   // Anna and Gone; the Exped review stays
        $this->assertTrue(Review::where('name', 'Exped person')->exists());
        $this->assertFalse(Review::where('name', 'Gone')->exists());
        $this->assertSame(6 + 1, Review::count());
        $this->assertSame(2, VideoReview::count());
        $this->assertFalse(VideoReview::where('title', 'Removed video')->exists());

        // a review that comes back (same name and title) keeps its trip and team links, and gets the trip of the export too
        $anna = Review::where('name', 'Anna K')->firstOrFail();
        $this->assertSame("Line one.\n\nLine two & more ’s", $anna->body);
        $this->assertEqualsCanonicalizing([$other->id, $langtang->id], $anna->trips->pluck('id')->all());
        $this->assertSame([$team->id], $anna->teamMembers->pluck('id')->all());
        $this->assertNull($anna->photo_media_id, 'no reviewer photo is imported');
        $this->assertSame('2022-03-04', $anna->reviewed_at->toDateString());

        // the videos: link, thumbnail, the trips they had, and the trips the old site showed them on
        $alice = VideoReview::where('youtube_url', 'https://www.youtube.com/watch?v=dmzJ3Brt8Ss')->firstOrFail();
        $this->assertSame([$other->id], $alice->trips->pluck('id')->all());
        $this->assertNotNull($alice->thumbnail_media_id);
        $gus = VideoReview::where('youtube_url', 'https://www.youtube.com/watch?v=abcdefghijk')->firstOrFail();
        $this->assertSame([$langtang->id], $gus->trips->pluck('id')->all());
        $this->assertSame(['Gus', 'Alice W'], VideoReview::orderBy('sort')->pluck('title')->all());   // newest first
        $this->assertSame(2, $done['thumbnails']['new']);
    }

    public function test_a_video_that_already_has_its_thumbnail_does_not_download_it_again(): void
    {
        $import = new ReviewCsvImport;
        $import->run($import->plan(ReviewCsvImport::read($this->csv($this->rows()))));
        $first = Http::recorded(fn (Request $r) => str_contains($r->url(), 'wp-content'))->count();
        $this->assertSame(2, $first);

        $done = $import->run($import->plan(ReviewCsvImport::read($this->csv($this->rows()))));   // run again: the same result, no new downloads

        $this->assertSame(2, Http::recorded(fn (Request $r) => str_contains($r->url(), 'wp-content'))->count());
        $this->assertSame(2, $done['thumbnails']['reused']);
        $this->assertSame(2, VideoReview::count());
        $this->assertSame(6, Review::count());
    }

    public function test_the_exped_reviews_can_be_replaced_too_and_a_bad_file_is_refused(): void
    {
        Review::create(['name' => 'Exped person', 'rating' => 5, 'body' => 'x', 'source' => 'exped']);
        $import = new ReviewCsvImport;
        $import->keepExped = false;
        $import->run($import->plan(ReviewCsvImport::read($this->csv($this->rows()))));
        $this->assertFalse(Review::where('source', 'exped')->exists());

        $bad = tempnam(sys_get_temp_dir(), 'bad').'.csv';
        file_put_contents($bad, "a,b\n1,2\n");
        $this->expectException(\RuntimeException::class);
        ReviewCsvImport::read($bad);
    }

    public function test_the_command_has_a_dry_run(): void
    {
        Review::create(['name' => 'Keep me', 'rating' => 5, 'body' => 'x', 'source' => 'tripadvisor']);

        $this->artisan('reviews:import-csv', ['file' => $this->csv($this->rows()), '--dry-run' => true])->expectsOutputToContain('Dry run: nothing was changed.')->assertExitCode(0);
        $this->assertTrue(Review::where('name', 'Keep me')->exists());

        $this->artisan('reviews:import-csv', ['file' => $this->csv($this->rows())])->assertExitCode(0);
        $this->assertFalse(Review::where('name', 'Keep me')->exists());
        $this->assertSame(6, Review::count());
    }
}
