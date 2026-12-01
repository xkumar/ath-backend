<?php

namespace App\Filament\Actions;

use App\Filament\Resources\Trips\TripResource;
use App\Models\Activity;
use App\Models\Destination;
use App\Models\Region;
use App\Support\TripImport\UrlImport;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use RuntimeException;

/** The "Import from current site" button of the Trips list: reads a trip page of the old site and saves it as a draft. */
class ImportTripFromSite
{
    public static function make(): Action
    {
        return Action::make('import-from-site')
            ->label('Import from current site')
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->modalHeading('Import a trip from the current site')
            ->modalDescription('Paste the address of a trip on acethehimalaya.com. Its content is read into the fields of a new trip, saved as a draft (not published) so you can review it. If a trip with the same address is already here, its content is replaced with the new content (its departures, bookings and prices per date stay, and so does its Draft or Published state). Pictures already in the media library are reused, not downloaded again. This takes up to a minute.')
            ->modalSubmitActionLabel('Import trip')
            ->schema([
                TextInput::make('url')->label('Trip address')->placeholder('https://www.acethehimalaya.com/trip/everest-base-camp-trek/')->url()->required()->maxLength(500),
                Select::make('destination_id')->label('Destination')->options(fn () => Destination::orderBy('sort')->orderBy('name')->pluck('name', 'id'))->live()->placeholder('Find from the page')->helperText('Leave empty to take it from the page.'),
                Select::make('activity_id')->label('Activity')->options(fn ($get) => Activity::query()->when($get('destination_id'), fn ($q, $d) => $q->where('destination_id', $d))->orderBy('sort')->orderBy('name')->pluck('name', 'id'))->placeholder('Find from the page')->helperText('Leave empty to take it from the page.'),
                Select::make('region_ids')->label('Regions')->multiple()->options(fn () => Region::orderBy('name')->pluck('name', 'id'))->helperText('The old trip page does not name its region: pick it here if you want it set.'),
            ])
            ->action(function (array $data, Action $action, $livewire) {
                $existed = \App\Models\Trip::withTrashed()->where('slug', basename(rtrim((string) strtok($data['url'], '?#'), '/')))->exists();   // its content is replaced, not a new draft
                try {
                    $trip = (new UrlImport)->run($data['url'], $data['destination_id'] ?? null, $data['activity_id'] ?? null, array_map('intval', $data['region_ids'] ?? []));
                } catch (RuntimeException $e) {
                    Notification::make()->title('The trip was not imported')->body($e->getMessage())->danger()->send();
                    $action->halt();

                    return;
                }
                Notification::make()->title($existed ? 'Trip content replaced' : 'Trip imported as a draft')->body('Review it below: the "Import review" button lists what was found and what to check.')->success()->send();
                $livewire->redirect(TripResource::getUrl('edit', ['record' => $trip]));
            });
    }

    /** The "Import review" button of a trip's edit page: what the import found, and "Mark as reviewed". */
    public static function review(): Action
    {
        return Action::make('import-review')
            ->label('Import review')
            ->icon('heroicon-o-clipboard-document-check')
            ->color('warning')
            ->visible(fn ($record) => filled($record?->import_report))
            ->modalHeading('Review of the import')
            ->modalContent(fn ($record) => view('filament.trip-import-report', ['report' => (array) $record->import_report, 'trip' => $record]))
            ->modalSubmitActionLabel('Mark as reviewed')
            ->modalCancelActionLabel('Close')
            ->action(function ($record, $livewire) {
                $record->forceFill(['import_report' => null])->saveQuietly();
                Notification::make()->title('Marked as reviewed')->success()->send();
                $livewire->redirect(TripResource::getUrl('edit', ['record' => $record]));
            });
    }
}
