<?php

namespace App\Filament\Resources\Icons\Pages;

use App\Filament\Resources\Icons\IconResource;
use Filament\Resources\Pages\ManageRecords;

class ManageIcons extends ManageRecords
{
    protected static string $resource = IconResource::class;

    public function getSubheading(): ?string
    {
        return 'Every icon of the site by the name pages use for it. Replace one by editing it and uploading a new SVG; the site shows the new drawing after a few minutes.';
    }

    protected function getHeaderActions(): array
    {
        return [IconResource::createAction()];
    }
}
