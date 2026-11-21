<?php

namespace App\Filament\Resources\Trips\Pages;

use App\Filament\Resources\Trips\TripResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTrip extends CreateRecord
{
    protected static string $resource = TripResource::class;

    /** The packing categories from the form (not a column of the trip), saved in afterCreate. */
    protected ?array $pendingPacking = null;

    protected ?array $pendingFaqs = null;

    protected ?array $pendingNotices = null;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->pendingPacking = $data['packingGroups'] ?? null;
        unset($data['packingGroups']);
        $this->pendingFaqs = $data['faqGroups'] ?? null;
        unset($data['faqGroups']);
        $this->pendingNotices = $data['goodItems'] ?? null;
        unset($data['goodItems']);

        return $data;
    }

    protected function afterCreate(): void
    {
        if ($this->pendingNotices !== null) {
            \App\Support\NoticeSync::apply($this->getRecord(), $this->pendingNotices);
        }
        if ($this->pendingFaqs !== null) {
            \App\Support\FaqSync::apply($this->getRecord(), $this->pendingFaqs);
        }
        if ($this->pendingPacking !== null) {
            \App\Support\PackingSync::apply($this->getRecord(), $this->pendingPacking);
        }
    }
}
