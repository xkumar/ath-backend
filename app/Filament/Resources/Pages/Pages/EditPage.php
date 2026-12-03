<?php

namespace App\Filament\Resources\Pages\Pages;

use App\Filament\Resources\Pages\PageResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditPage extends EditRecord
{
    use KeepsTeamIntro;

    protected static string $resource = PageResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return $this->toTeamField($data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->fromTeamField($data);
    }

    protected function getHeaderActions(): array
    {
        return [
            \App\Filament\Actions\ViewOnSite::make(),
            \App\Filament\Resources\Pages\PageResource::duplicateAction(),
            ...\App\Filament\Support\Trash::rowActions(),
        ];
    }
}
