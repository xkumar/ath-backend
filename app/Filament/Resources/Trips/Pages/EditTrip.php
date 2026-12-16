<?php

namespace App\Filament\Resources\Trips\Pages;

use App\Filament\Resources\Trips\TripResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditTrip extends EditRecord
{
    protected static string $resource = TripResource::class;

    /** The packing categories from the form (not a column of the trip), saved in afterSave. */
    protected ?array $pendingPacking = null;

    /** The FAQ groups from the form (not a column of the trip), saved in afterSave. */
    protected ?array $pendingFaqs = null;

    protected ?array $pendingNotices = null;

    /** The picked related trips (ids in order), saved in afterSave. */
    protected ?array $pendingRelated = null;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->pendingPacking = $data['packingGroups'] ?? null;
        unset($data['packingGroups']);
        $this->pendingFaqs = $data['faqGroups'] ?? null;
        unset($data['faqGroups']);
        $this->pendingNotices = $data['goodItems'] ?? null;
        unset($data['goodItems']);
        $this->pendingRelated = isset($data['relatedTripIds']) ? array_values((array) $data['relatedTripIds']) : null;
        unset($data['relatedTripIds']);

        return $data;
    }

    /** The relation managers are shown as tabs inside the form, not below it. */
    public function getRelationManagersContentComponent(): \Filament\Schemas\Components\Component
    {
        return \Filament\Schemas\Components\Group::make()->hidden();
    }

    /** Turns the start dates chosen in the calendar into departures (end date = start + trip days - 1). */
    protected function afterSave(): void
    {
        if ($this->pendingNotices !== null) {
            \App\Support\NoticeSync::apply($this->getRecord(), $this->pendingNotices);
            $this->pendingNotices = null;
        }
        if ($this->pendingRelated !== null) {
            $trip = $this->getRecord();
            $trip->relatedTrips()->sync(collect($this->pendingRelated)->reject(fn ($id) => (int) $id === (int) $trip->id)->values()->mapWithKeys(fn ($id, $i) => [(int) $id => ['sort' => $i]])->all());
            $this->pendingRelated = null;
        }
        if ($this->pendingFaqs !== null) {
            \App\Support\FaqSync::apply($this->getRecord(), $this->pendingFaqs);
            $this->pendingFaqs = null;
        }
        if ($this->pendingPacking !== null) {
            \App\Support\PackingSync::apply($this->getRecord(), $this->pendingPacking);
            $this->pendingPacking = null;
        }

        // private trip dates: only while "Show dates" is on; switched off, the chosen dates are kept for later
        $private = $this->form->getRawState()['private_dates'] ?? null;
        if ($this->getRecord()->private_show_dates && is_array($private)) {
            $this->data['private_dates'] = \App\Support\DepartureSync::apply($this->getRecord()->fresh(), $private, kind: 'private')['dates'];
        }

        $dates = $this->form->getRawState()['departure_dates'] ?? null;
        if (! is_array($dates)) {
            return;
        }
        $trip = $this->getRecord()->fresh();
        $result = \App\Support\DepartureSync::apply($trip, $dates, (array) ($this->form->getRawState()['departure_edits'] ?? []));

        // the calendar now shows what is stored 
        $this->data['departure_dates'] = $result['dates'];
        $this->data['departure_edits'] = [];

        if ($result['created'] || $result['removed']) {
            \Filament\Notifications\Notification::make()->title('Departures updated')
                ->body("{$result['created']} added, {$result['removed']} removed".($result['with_bookings'] ? " ({$result['with_bookings']} had bookings: those bookings stay in Bookings)" : ''))
                ->success()->send();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            \App\Filament\Actions\ImportTripFromSite::review(),
            \App\Filament\Actions\ViewOnSite::make(),
            \App\Filament\Resources\Trips\TripResource::duplicateAction(),
            ...\App\Filament\Support\Trash::rowActions(),
        ];
    }
}
