<?php

namespace App\Filament\Resources\SeasonOffers\Pages;

use App\Filament\Resources\SeasonOffers\SeasonOfferResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSeasonOffers extends ManageRecords
{
    protected static string $resource = SeasonOfferResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
