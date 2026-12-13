<?php

namespace Tests\Feature;

use App\Filament\Curator\ListMedia;
use App\Models\User;
use App\Support\MediaImporter;
use App\Support\WordPressMediaImport;
use Awcodes\Curator\Models\Media;
use Database\Seeders\ReferenceDataSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class WordPressMediaImportTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private function item(int $id, string $file, string $attached, string $date, string $title = 'A photo'): string
    {
        return '<item><title>'.$title.'</title><wp:post_id>'.$id.'</wp:post_id><wp:post_date>'.$date.'</wp:post_date><wp:post_type>attachment</wp:post_type>'
            .'<excerpt:encoded><![CDATA[Its caption]]></excerpt:encoded><content:encoded><![CDATA[Its description]]></content:encoded>'
            .'<wp:attachment_url>https://www.acethehimalaya.com/wp-content/uploads/'.$file.'</wp:attachment_url>'
            .'<wp:postmeta><wp:meta_key>_wp_attached_file</wp:meta_key><wp:meta_value>'.$attached.'</wp:meta_value></wp:postmeta>'
            .'<wp:postmeta><wp:meta_key>_wp_attachment_image_alt</wp:meta_key><wp:meta_value>Its alt</wp:meta_value></wp:postmeta></item>';
    }

    private function xml(string ...$items): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:wp="http://wordpress.org/export/1.2/"><channel><title>Old</title>'
            .implode('', $items).'<item><title>A page</title><wp:post_type>page</wp:post_type></item></channel></rss>';
    }

    private function file(string $xml): string
    {
        $p = tempnam(sys_get_temp_dir(), 'wxr');
        file_put_contents($p, $xml);

        return $p;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        MediaImporter::reset();
    }

    public function test_files_go_into_their_year_and_month_folder_with_their_texts(): void
    {
        $xml = $this->xml($this->item(1, '2019/05/Everest View.png', '2019/05/Everest View.png', '2019-05-14 10:00:00'), $this->item(2, 'logo.png', 'logo.png', '2021-03-02 09:00:00'));
        $plan = WordPressMediaImport::plan($this->file($xml));
        $this->assertSame(2, $plan['found']);
        $this->assertSame(['2019/05/Everest View.png', '2021/03/logo.png'], array_column($plan['items'], 'path'));

        Http::fake(['www.acethehimalaya.com/*' => Http::response(base64_decode(self::PNG))]);
        $r = WordPressMediaImport::run($plan['items']);

        $this->assertSame([1, 1], [$r['added'], $r['existing']]);   // the two files are the same picture: one is added, the other found
        $m = Media::where('path', '2019/05/Everest View.png')->firstOrFail();
        $this->assertSame(['A photo', 'Its alt', 'Its caption', 'Its description'], [$m->title, $m->alt, $m->caption, $m->description]);
        $this->assertSame('2019-05-14', $m->created_at->format('Y-m-d'));
        $this->assertSame('https://www.acethehimalaya.com/wp-content/uploads/2019/05/Everest View.png', $m->source_url);
        Storage::disk('public')->assertExists('2019/05/Everest View.png');
    }

    public function test_what_is_already_in_the_library_is_ignored(): void
    {
        $xml = $this->xml($this->item(1, '2019/05/a.png', '2019/05/a.png', '2019-05-14 10:00:00'), $this->item(2, '2019/06/b.png', '2019/06/b.png', '2019-06-01 10:00:00'));
        Http::fake(['www.acethehimalaya.com/*' => Http::response(base64_decode(self::PNG))]);

        $first = WordPressMediaImport::plan($this->file($xml));
        WordPressMediaImport::run([$first['items'][0]]);   // only the first is imported

        $again = WordPressMediaImport::plan($this->file($xml));
        $this->assertSame(2, $again['found']);
        $this->assertSame(1, $again['existing']);
        $this->assertSame(['2019/06/b.png'], array_column($again['items'], 'path'));

        // the second has the same content as the first: it is not added again
        $r = WordPressMediaImport::run($again['items']);
        $this->assertSame(['added' => 0, 'existing' => 1], ['added' => $r['added'], 'existing' => $r['existing']]);
        $this->assertSame(1, Media::whereNotNull('source_url')->count());
        Storage::disk('public')->assertMissing('2019/06/b.png');
    }

    public function test_a_failed_download_is_counted_and_a_wrong_file_is_refused(): void
    {
        Http::fake(['www.acethehimalaya.com/*' => Http::response('', 404)]);
        $plan = WordPressMediaImport::plan($this->file($this->xml($this->item(1, '2019/05/a.png', '2019/05/a.png', '2019-05-14 10:00:00'))));
        $r = WordPressMediaImport::run($plan['items']);
        $this->assertSame([0, 1], [$r['added'], $r['failed']]);
        $this->assertSame(0, Media::whereNotNull('source_url')->count());

        $this->expectException(\RuntimeException::class);
        WordPressMediaImport::plan($this->file('<html><body>no</body></html>'));
    }

    public function test_only_the_old_sites_files_of_a_known_kind_are_brought_in(): void
    {
        Http::fake([
            '*page.png' => Http::response('<html>Not found</html>'),
            '*icon.svg' => Http::response('<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script><rect width="1" height="1"/></svg>'),
            '*' => Http::response(base64_decode(self::PNG)),
        ]);
        $item = fn (string $url, string $path) => ['url' => $url, 'path' => $path, 'title' => '', 'alt' => '', 'caption' => '', 'description' => '', 'date' => null];
        $r = WordPressMediaImport::run([
            $item('http://169.254.169.254/latest/meta.png', '2019/05/meta.png'),
            $item('https://www.acethehimalaya.com/wp-content/uploads/2019/05/run.exe', '2019/05/run.exe'),
            $item('https://www.acethehimalaya.com/wp-content/uploads/2019/05/page.png', '2019/05/page.png'),
            $item('https://www.acethehimalaya.com/wp-content/uploads/2019/05/icon.svg', '2019/05/icon.svg'),
        ]);

        $this->assertSame([1, 3], [$r['added'], $r['failed']]);
        Http::assertSentCount(2);   // the other host and the unknown kind were never asked for
        $svg = Storage::disk('public')->get('2019/05/icon.svg');
        $this->assertStringNotContainsString('script', $svg);
        $this->assertStringNotContainsString('onload', $svg);
    }

    public function test_the_button_on_the_media_library_runs_the_import_with_progress(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        Http::fake(['www.acethehimalaya.com/*' => Http::response(base64_decode(self::PNG))]);

        $xml = $this->xml($this->item(1, '2019/05/a.png', '2019/05/a.png', '2019-05-14 10:00:00'));
        $upload = UploadedFile::fake()->createWithContent('export.xml', $xml);

        $page = Livewire::test(ListMedia::class)
            ->callAction('import-from-old-site', ['file' => $upload])
            ->assertSet('mediaImport.found', 1)
            ->assertSee('Importing from the old site');
        $page->call('importMediaBatch')->assertSet('mediaImport', null);

        $this->assertSame(1, Media::whereNotNull('source_url')->count());
        Storage::disk('public')->assertExists('2019/05/a.png');
    }
}
