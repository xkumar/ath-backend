<?php

namespace Tests\Feature;

use Awcodes\Curator\Components\Forms\Uploader;
use Awcodes\Curator\Facades\Curator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Tests\TestCase;

/** Files uploaded in the admin keep their own name: spaces become hyphens, and a name that is taken is never overwritten. */
class UploadFileNamesTest extends TestCase
{
    use RefreshDatabase;

    /** An upload as Livewire holds it before it is saved (its name is kept in the temporary file's own name). */
    private function upload(string $original): TemporaryUploadedFile
    {
        $tmp = UploadedFile::fake()->image($original, 40, 30);
        $name = 'abc123-meta'.base64_encode($original).'-.'.$tmp->getClientOriginalExtension();
        FileUploadConfiguration::storage()->putFileAs(FileUploadConfiguration::path(), $tmp, $name);

        return TemporaryUploadedFile::createFromLivewire($name);
    }

    private function store(string $original): array
    {
        $disk = Storage::fake('public');
        $uploader = Uploader::make('file')->disk('public')->preserveFilenames(Curator::shouldPreserveFilenames());

        return $uploader->storeUploadedFile($this->upload($original));
    }

    public function test_uploads_keep_their_name_with_hyphens_instead_of_spaces(): void
    {
        $this->assertTrue(Curator::shouldPreserveFilenames());
        $stored = $this->store('Kala Patthar Sunrise View.JPG');

        $this->assertSame('kala-patthar-sunrise-view.jpg', basename($stored['path']));
        Storage::disk('public')->assertExists($stored['path']);
    }

    public function test_every_picture_field_keeps_names_too(): void
    {
        $this->assertTrue(\Awcodes\Curator\Components\Forms\CuratorPicker::make('photo')->shouldPreserveFilenames());
    }

    public function test_a_second_upload_with_the_same_name_gets_a_number_and_the_first_is_kept(): void
    {
        Storage::fake('public');
        $uploader = Uploader::make('file')->disk('public')->preserveFilenames(true);
        $first = $uploader->storeUploadedFile($this->upload('Namche Bazaar.jpg'));
        $second = $uploader->storeUploadedFile($this->upload('Namche Bazaar.jpg'));

        $this->assertSame('namche-bazaar.jpg', basename($first['path']));
        $this->assertMatchesRegularExpression('/^namche-bazaar-\d+\.jpg$/', basename($second['path']));
        $this->assertNotSame($first['path'], $second['path']);
        Storage::disk('public')->assertExists($first['path']);
        Storage::disk('public')->assertExists($second['path']);
    }
}
