<?php

namespace App\Filament\Curator;

use Awcodes\Curator\Facades\Curator;
use Awcodes\Curator\Resources\Media\Tables\MediaTable as BaseMediaTable;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\View as SchemaView;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\Layout\View;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Media library grid: small 3:2 thumbnails; clicking an image opens its editor.
 * Checkboxes and the bulk delete appear only after pressing "Select multiple images".
 */
class MediaTable extends BaseMediaTable
{
    public static function configure(Table $table): Table
    {
        $livewire = $table->getLivewire();
        // Read lazily: the table is built before a header-button press is applied, but rendered after it.
        $selecting = fn (): bool => (bool) ($livewire->selecting ?? false);
        $grid = ($livewire->layoutView ?? 'grid') === 'grid';

        $table = parent::configure($table)
            ->searchable(['title', 'alt', 'caption', 'description', 'name'])
            // no page numbers: the grid grows by a "Load more" button under it, like the WordPress media library
            ->paginated(false)
            ->modifyQueryUsing(fn ($query) => $query->limit($livewire->loaded ?? ListMedia::STEP))
            ->selectable($selecting)
            ->toolbarActions([Curator::configureDeleteAction(DeleteBulkAction::make()->authorizeIndividualRecords()->visible($selecting))]);

        if ($grid) {
            // the card is its own button: without recordAction(null) Filament wraps each record in a second one, which breaks the grid
            $table->recordActions([static::detailsAction($livewire)])->recordAction(null)->contentGrid(['md' => 3, 'lg' => 5, 'xl' => 6, '2xl' => 8]);
        }

        return $table;
    }

    public static function getDefaultGridTableColumns(): array
    {
        $hidden = ['style' => 'display: none;'];

        return [
            View::make('curator.media-card'),
            TextColumn::make('name')->extraAttributes($hidden)->searchable()->sortable(),
            TextColumn::make('created_at')->extraAttributes($hidden)->sortable(),
        ];
    }

    /** The pop-up that opens when an image is clicked: preview and file details on the left, text fields on the right. */
    protected static function detailsAction($livewire): EditAction
    {
        // neighbours on the current page, for the Previous / Next arrows
        $neighbours = function ($record) use ($livewire): array {
            $ids = $livewire->getTableRecords()->pluck('id')->map(fn ($id) => (string) $id)->values();
            $at = $ids->search((string) $record->getKey());

            return $at === false ? ['prev' => null, 'next' => null, 'position' => null, 'total' => $ids->count()]
                : ['prev' => $ids->get($at - 1), 'next' => $ids->get($at + 1), 'position' => $at + 1, 'total' => $ids->count()];
        };

        return EditAction::make('edit')
            ->label('Edit')
            // it is a pop-up, not a link to the edit page: without this, newer Filament versions see the page's address and do nothing on click
            ->modal()
            ->modalHeading(fn ($record) => $record->title ?: $record->pretty_name)
            ->modalWidth(Width::SevenExtraLarge)
            ->modalSubmitActionLabel('Save changes')
            ->schema([
                Grid::make(['default' => 1, 'lg' => 5])->schema([
                    SchemaView::make('curator.media-modal')->columnSpan(['lg' => 3])->viewData(fn ($record) => $neighbours($record)),
                    Group::make([
                        ...MediaForm::textFields(),
                        Actions::make([
                            Curator::configureDeleteAction(DeleteAction::make('deleteImage'))->label('Delete image')->icon('heroicon-o-trash')->cancelParentActions(),
                        ]),
                    ])->columnSpan(['lg' => 2]),
                ]),
            ]);
    }
}
