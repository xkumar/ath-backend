<?php

namespace App\Filament\Support;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;

/**
 * The trash of the admin lists: a record is moved to the trash first (it can be restored), and deleted permanently from there.
 * Trips, blog posts and pages also show their state as Draft, Published or Trashed.
 */
class Trash
{
    /** Why a record cannot be deleted for good: other records still point to it (a trip with bookings, a picture in use...). */
    private static function refuse(string $what): void
    {
        Notification::make()
            ->title("{$what} cannot be deleted permanently")
            ->body('Other records still depend on it (for example bookings or payments). Keep it in the trash: it is not shown on the website.')
            ->danger()
            ->send();
    }

    /** Deletes one record for good; false (and a message) when the database refuses because of records that belong to it. */
    public static function purge(Model $record): bool
    {
        try {
            return (bool) $record->forceDelete();
        } catch (QueryException) {
            self::refuse('"'.(string) ($record->title ?? $record->name ?? '#'.$record->getKey()).'"');

            return false;
        }
    }

    /** @return list<\Filament\Actions\Action> the buttons of a row (and of an edit page): move to trash, restore, delete permanently. */
    public static function rowActions(): array
    {
        return [
            DeleteAction::make()->label('Move to trash')->modalHeading('Move to the trash?')->modalDescription('It is no longer shown on the website. You can restore it from the trash.')->successNotificationTitle('Moved to the trash'),
            RestoreAction::make()->successNotificationTitle('Restored'),
            self::forceDelete(ForceDeleteAction::make()),
        ];
    }

    /** "Delete permanently" of one record. */
    public static function forceDelete(ForceDeleteAction $action): ForceDeleteAction
    {
        return $action
            ->label('Delete permanently')
            ->modalHeading('Delete permanently?')
            ->modalDescription('This removes it and what belongs to it for good. It cannot be undone.')
            ->using(fn (Model $record): bool => self::purge($record))
            ->successNotificationTitle('Deleted permanently');
    }

    /** The bulk buttons of a list. */
    public static function bulkActions(): BulkActionGroup
    {
        return BulkActionGroup::make([
            DeleteBulkAction::make()->label('Move to trash')->modalHeading('Move the selected to the trash?')->successNotificationTitle('Moved to the trash'),
            RestoreBulkAction::make(),
            ForceDeleteBulkAction::make()
                ->label('Delete permanently')
                ->modalDescription('This removes them and what belongs to them for good. It cannot be undone.')
                ->using(function (Collection $records): void {
                    $failed = 0;
                    foreach ($records as $record) {
                        if (! self::purge($record)) {
                            $failed++;
                        }
                    }
                    if ($failed === 0) {
                        Notification::make()->title('Deleted permanently')->success()->send();
                    }
                }),
        ]);
    }

    /** The state column of a list: Draft, Published, or Trashed (a deleted record). */
    public static function stateColumn(): TextColumn
    {
        return TextColumn::make('status')
            ->label('Status')
            ->badge()
            ->state(fn (Model $record): string => $record->trashed() ? 'trashed' : (string) $record->status)
            ->formatStateUsing(fn (string $state): string => ['draft' => 'Draft', 'published' => 'Published', 'trashed' => 'Trashed'][$state] ?? ucfirst($state))
            ->color(fn (string $state): string => match ($state) { 'published' => 'success', 'trashed' => 'danger', default => 'warning' });
    }

    /** The state filter of a list: Draft, Published or Trashed. Without a choice the trash is not shown. */
    public static function stateFilter(): SelectFilter
    {
        return SelectFilter::make('state')
            ->label('Status')
            ->options(['draft' => 'Draft', 'published' => 'Published', 'trashed' => 'Trashed'])
            ->query(function (Builder $query, array $data): Builder {
                $v = $data['value'] ?? null;
                if ($v === 'trashed') {
                    return $query->withoutGlobalScope(SoftDeletingScope::class)->whereNotNull($query->getModel()->getQualifiedDeletedAtColumn());
                }

                return $v ? $query->where($query->getModel()->qualifyColumn('status'), $v) : $query;
            });
    }
}
