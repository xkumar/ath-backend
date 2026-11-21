<?php

namespace App\Filament\Curator;

use Awcodes\Curator\Resources\Media\Pages\ListMedia as BaseListMedia;
use Filament\Actions\Action;

class ListMedia extends BaseListMedia
{
    /** When on, images show checkboxes and clicking picks them (for bulk delete). Off: clicking opens the editor. */
    public bool $selecting = false;

    public function toggleSelecting(): void
    {
        $this->selecting = ! $this->selecting;
        if (! $this->selecting) {
            $this->deselectAllTableRecords();
        }
    }

    /** Previous / Next arrows in the image pop-up: show another image of the page in the same pop-up. */
    public function goToMedia(string $id): void
    {
        $this->replaceMountedAction('edit', [], ['table' => true, 'recordKey' => $id]);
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
            ...parent::getHeaderActions(),
        ];
    }
}
