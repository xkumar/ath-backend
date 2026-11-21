<?php

namespace App\Filament\Resources\VideoReviews\Pages;

use App\Filament\Resources\VideoReviews\VideoReviewResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageVideoReviews extends ManageRecords
{
    protected static string $resource = VideoReviewResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
