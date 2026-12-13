<?php

namespace App\Filament\Curator;

use Awcodes\Curator\Components\Forms\Uploader;
use Awcodes\Curator\Components\Modals\CuratorPanel;
use Filament\Actions\Action;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;

/**
 * The pop-up that opens from every "add photos" button. Curator lists only the files that sit at the top level of the storage and shows
 * the folders as a list to click through (our photos are imported into many folders), which is not what the Media library page shows.
 * This one lists every file in one grid, newest first, exactly like the Media library, with no folders to open.
 * A picker limited to one folder still keeps to that folder.
 */
class MediaPanel extends CuratorPanel
{
    /** The open tab of the pop-up: "library" (pick a file that is already there) or "upload" (add new files), like the WordPress media window. */
    public string $tab = 'library';

    public function render(): View
    {
        return view('curator.panel');
    }

    /** The upload box of the Upload files tab: the chosen files show as small rows with a picture and the name, so you can see what was added. */
    public function form(Schema $schema): Schema
    {
        $form = parent::form($schema);
        foreach ($form->getComponents() as $component) {
            if ($component instanceof Uploader) {
                $component->imagePreviewHeight('90');
            }
        }

        return $form;
    }

    /** After files are added the pop-up shows the library again, with the new files selected. */
    public function addFilesAction(bool $insertAfter = false): Action
    {
        return parent::addFilesAction($insertAfter)->after(fn () => $this->tab = 'library');
    }

    public function getFiles(int $page = 0, bool $excludeSelected = false): array
    {
        if ($this->isLimitedToDirectory) {
            return parent::getFiles($page, $excludeSelected);
        }

        $paginator = $this->getMediaScope()->query()
            ->orderBy('created_at', $this->defaultSort)
            ->paginate($this->defaultLimit, page: $page);

        $this->currentPage = $paginator->currentPage();
        $this->mediaCount = $paginator->total();
        $this->lastPage = $paginator->lastPage();

        $this->getSubDirectories();
        $this->getBreadCrumbs();

        return collect($paginator->items())->map(fn ($item) => $item->toArray())->toArray();
    }

    /** No folder list: every file is already in the grid. */
    public function getSubDirectories(): void
    {
        if ($this->isLimitedToDirectory) {
            parent::getSubDirectories();

            return;
        }
        $this->subDirectories = [];
    }
}
