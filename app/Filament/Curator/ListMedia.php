<?php

namespace App\Filament\Curator;

use App\Support\MediaImporter;
use App\Support\MonthPathGenerator;
use App\Support\RestoreOriginalNames;
use App\Support\WordPressMediaImport;
use Awcodes\Curator\Enums\MimeType;
use Awcodes\Curator\Facades\Curator;
use Awcodes\Curator\Models\Media;
use Awcodes\Curator\Resources\Media\Pages\ListMedia as BaseListMedia;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;

class ListMedia extends BaseListMedia
{
    /** Files dropped anywhere on the page, waiting to be saved (see drop-upload.blade.php). */
    public array $dropped = [];

    /** Saves the dropped files in the library, in the folder of this year and month; a picture that is already there is not added again. */
    public function saveDropped(): void
    {
        $max = Curator::getMaxSize();
        $types = Curator::getAcceptedFileTypes();
        $added = $existing = $refused = 0;
        $disk = Storage::disk('public');

        foreach ((array) $this->dropped as $file) {
            if (! $file instanceof TemporaryUploadedFile) {
                continue;
            }
            if ($file->getSize() > $max * 1024) {
                $refused++;

                continue;
            }
            // what the file is comes from its content, not from the name the browser sent: the server serves it by its extension
            $bytes = (string) $file->get();
            $given = $file->getClientOriginalExtension();
            $type = MimeType::refineDetectedType(MimeType::detectFromContents($bytes), $given, fn (): string => $bytes);
            $ext = MimeType::resolveExtension($type, $given);
            $svg = Curator::isSvg($ext) || Curator::isSvgMimeType($type) ? Curator::sanitizeSvg($bytes) : null;
            if (! MimeType::isAccepted($type, $types) || $svg === '') {
                $refused++;

                continue;
            }
            $dir = app(MonthPathGenerator::class)->getPath(Curator::getDirectory());
            $base = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'file';
            $path = $dir.'/'.$base.'.'.$ext;
            for ($n = 1; $disk->exists($path); $n++) {
                $path = $dir.'/'.$base.'-'.$n.'.'.$ext;
            }
            $disk->put($path, $svg ?? $bytes, 'public');
            $before = Media::count();
            MediaImporter::fromPath($path, null, true);
            Media::count() > $before ? $added++ : $existing++;
        }
        $this->dropped = [];
        $this->resetPage();

        $body = $added.' added'.($existing ? ', '.$existing.' already in the library' : '').($refused ? ', '.$refused.' not accepted (too big or not an allowed type)' : '').'.';
        Notification::make()->title($added ? 'Upload finished' : 'Nothing new was added')->body($body)->{$added ? 'success' : 'warning'}()->send();
    }

    /** How many files each press of "Load more" adds. */
    public const STEP = 24;

    /** How many files the grid shows now. */
    public int $loaded = self::STEP;

    public function loadMore(): void
    {
        $this->loaded += self::STEP;
    }

    /** A new search, filter or sort starts again from the first files. */
    public function resetPage(?string $pageName = null): void
    {
        $this->loaded = self::STEP;
        parent::resetPage($pageName);
    }

    /** "Showing 24 of 1365" and the Load more button under the grid. */
    public function getFooter(): ?View
    {
        $total = $this->getFilteredTableQuery()->clone()->limit(null)->count();

        return view('curator.load-more', ['shown' => min($this->loaded, $total), 'total' => $total, 'max' => Curator::getMaxSize()]);
    }

    /** When on, images show checkboxes and clicking picks them (for bulk delete). Off: clicking opens the editor. */
    public bool $selecting = false;

    public function toggleSelecting(): void
    {
        $this->selecting = ! $this->selecting;
        if (! $this->selecting) {
            $this->deselectAllTableRecords();
        }
    }

    /** The import from the old site that is running: the list of files, how far it is, and the results so far. Null when none runs. */
    public ?array $mediaImport = null;

    /** The "Import from old site" button: the WordPress export file in, the files downloaded in small batches with a progress bar. */
    protected function importAction(): Action
    {
        return Action::make('import-from-old-site')
            ->label('Import from old site')
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->modalHeading('Import media from the old site')
            ->modalDescription('Upload the export file of the old WordPress site (Tools > Export > Media). Each file is downloaded and saved in a folder for the year and month it was uploaded. Files that are already in the library are skipped.')
            ->modalSubmitActionLabel('Start import')
            ->schema([
                FileUpload::make('file')->label('WordPress export file (.xml)')->required()->disk('local')->directory('media-import')->visibility('private')->maxSize(25600)
                    ->acceptedFileTypes(['text/xml', 'application/xml', 'application/octet-stream', 'text/plain']),
            ])
            ->action(function (array $data, Action $action) {
                $file = $data['file'];
                try {
                    $plan = WordPressMediaImport::plan(Storage::disk('local')->path($file));
                } catch (RuntimeException $e) {
                    Notification::make()->title('Nothing was imported')->body($e->getMessage())->danger()->send();
                    $action->halt();

                    return;
                } finally {
                    Storage::disk('local')->delete($file);
                }
                if (! $plan['items']) {
                    Notification::make()->title($plan['found'] ? 'Everything in that file is already in the library' : 'That file has no media')->body($plan['found'].' found, '.$plan['existing'].' already imported.')->warning()->send();

                    return;
                }
                $this->mediaImport = ['items' => $plan['items'], 'at' => 0, 'found' => $plan['found'], 'added' => 0, 'existing' => $plan['existing'], 'failed' => 0, 'errors' => []];
            });
    }

    /** The "Restore original names" button: imported pictures get the file names they had on the old site, and the texts follow. */
    protected function restoreNamesAction(): Action
    {
        return Action::make('restore-original-names')
            ->label('Restore original names')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading('Restore the original file names')
            ->modalDescription(function (): string {
                $r = RestoreOriginalNames::run(dry: true);
                $n = count($r['renamed']);
                if (! $n && ! $r['texts']) {
                    return 'Every imported picture already has its original name. Nothing needs to change.';
                }
                $example = $n ? ' For example '.basename((string) array_key_first($r['renamed'])).' becomes '.basename((string) reset($r['renamed'])).'.' : '';

                return $n.' imported '.Str::plural('picture', $n).' will be renamed and '.$r['texts'].' '.Str::plural('text', $r['texts']).' updated to match.'.$example
                    .($r['skipped'] ? ' '.count($r['skipped']).' cannot be renamed and will be left as they are.' : '')
                    .' Pictures you uploaded yourself are not touched. There is no undo, so have a backup.';
            })
            ->modalSubmitActionLabel('Rename now')
            ->action(function (): void {
                @set_time_limit(600);
                $r = RestoreOriginalNames::run();
                $body = count($r['renamed']).' renamed, '.$r['texts'].' texts updated.'
                    .($r['skipped'] ? ' Not renamed: '.implode('; ', array_slice($r['skipped'], 0, 5)).(count($r['skipped']) > 5 ? ' and '.(count($r['skipped']) - 5).' more' : '') : '');
                Notification::make()->title('Original names restored')->body($body)->{$r['skipped'] ? 'warning' : 'success'}()->persistent()->send();
                $this->resetPage();
            });
    }

    /** One step of the running import (called again and again by the progress bar). */
    public function importMediaBatch(): void
    {
        $i = $this->mediaImport;
        if (! $i) {
            return;
        }
        $batch = array_slice($i['items'], $i['at'], 4);
        $r = WordPressMediaImport::run($batch);
        $i['at'] += count($batch);
        $i['added'] += $r['added'];
        $i['existing'] += $r['existing'];
        $i['failed'] += $r['failed'];
        $i['errors'] = array_slice([...$i['errors'], ...$r['errors']], -20);
        $this->mediaImport = $i;
        if ($i['at'] >= count($i['items'])) {
            $this->finishMediaImport();
        }
    }

    public function cancelMediaImport(): void
    {
        $this->finishMediaImport(cancelled: true);
    }

    private function finishMediaImport(bool $cancelled = false): void
    {
        $i = $this->mediaImport;
        $this->mediaImport = null;
        Notification::make()->title($cancelled ? 'Import stopped' : 'Import finished')
            ->body($i['added'].' added, '.$i['existing'].' already in the library'.($i['failed'] ? ', '.$i['failed'].' could not be downloaded' : '').'.')
            ->{$i['failed'] ? 'warning' : 'success'}()->persistent()->send();
    }

    /** Previous / Next arrows in the image pop-up: show another image of the page in the same pop-up. */
    public function goToMedia(string $id): void
    {
        $this->replaceMountedAction('edit', [], ['table' => true, 'recordKey' => $id]);
    }

    /** The progress bar of a running import, right under the page title. */
    public function getSubheading(): string|Htmlable|null
    {
        return $this->mediaImport ? new HtmlString(view('curator.import-progress', ['i' => $this->mediaImport])->render()) : parent::getSubheading();
    }

    public function getHeaderActions(): array
    {
        return [
            Action::make('select-multiple')
                ->label(fn () => $this->selecting ? 'Cancel selection' : 'Select multiple images')
                ->icon(fn () => $this->selecting ? 'heroicon-o-x-mark' : 'heroicon-o-check-circle')
                ->color(fn () => $this->selecting ? 'warning' : 'gray')
                ->visible(fn () => $this->layoutView === 'grid')
                ->action(fn () => $this->toggleSelecting()),
            $this->importAction(),
            $this->restoreNamesAction(),
            ...parent::getHeaderActions(),
        ];
    }
}
