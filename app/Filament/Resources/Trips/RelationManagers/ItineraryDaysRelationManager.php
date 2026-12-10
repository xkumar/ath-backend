<?php

namespace App\Filament\Resources\Trips\RelationManagers;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\{FileUpload, Repeater, RichEditor, Select, Textarea, TextInput};
use Filament\Schemas\Components\Grid;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ItineraryDaysRelationManager extends RelationManager
{
    protected static string $relationship = 'itineraryDays';

    protected static ?string $title = 'Itinerary';

    public static function getIcon(\Illuminate\Database\Eloquent\Model $ownerRecord, string $pageClass): string|\BackedEnum|\Illuminate\Contracts\Support\Htmlable|null
    {
        return 'heroicon-o-calendar-days';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(12)->components([
            TextInput::make('day_no')->numeric()->required()->label('Day')->minValue(1)->maxValue(9999)->maxLength(4)->columnSpan(['default' => 12, 'sm' => 3, 'md' => 2]),
            TextInput::make('title')->required()->columnSpan(['default' => 12, 'sm' => 9, 'md' => 10]),
            RichEditor::make('summary')->label('Short itinerary text')->columnSpanFull()
                ->toolbarButtons([['bold', 'italic', 'link'], ['undo', 'redo']])
                ->minHeight('4rem')->maxHeight('4rem')
                ->helperText('One or two lines for the "Short itinerary" list.'),
            RichEditor::make('body')->label('Full day description')->columnSpanFull()
                ->minHeight('14rem')->maxHeight('14rem'),
            Repeater::make('altitudes')->label('Max. altitude')->columnSpanFull()->defaultItems(1)->addActionLabel('Add place')->reorderable()
                ->helperText('One row per place. Feet are worked out automatically.')
                ->table([
                    TableColumn::make('Place')->width('320px'),
                    TableColumn::make('Altitude')->width('180px'),
                ])->schema([
                    TextInput::make('place')->placeholder('Lukla'),
                    TextInput::make('altitude_m')->numeric()->minValue(0)->suffix('m'),
                ]),
            Repeater::make('activities')->label('Activities and duration')->columnSpanFull()->defaultItems(0)->addActionLabel('Add activity')->reorderable()
                ->table([
                    TableColumn::make('Activity')->width('180px'),
                    TableColumn::make('Duration'),
                ])->schema([
                    Select::make('type')->options(fn () => \App\Support\ActivityTypes::options())->required()->default('trek'),
                    TextInput::make('duration')->required()->placeholder('5-6 hrs to Manthali (peak season)'),
                ]),
            Grid::make(['default' => 1, 'md' => 2])->columnSpanFull()->schema([
                TextInput::make('distance_km')->label('Trekking distance')->numeric()->minValue(0)->step(0.1)->suffix('km')->placeholder('8')->helperText('Miles are worked out automatically.'),
                TextInput::make('driving_distance_km')->label('Driving distance')->numeric()->minValue(0)->step(0.1)->suffix('km')->placeholder('120')->helperText('For a transfer by road. Shown in km and miles.'),
                TextInput::make('accommodation')->label('Overnight')->placeholder('Guesthouse'),
                \Filament\Forms\Components\CheckboxList::make('meal_options')->label('Meals')->options(\App\Support\Meals::OPTIONS)->columns(4)->columnSpanFull()   // all four on one line
                    ->dehydrateStateUsing(fn ($state) => $state ?: null)
                    ->helperText('Tick the meals included on this day. The trip page shows them as one line, e.g. "Breakfast, lunch and dinner included".'),
            ]),
            \Awcodes\Curator\Components\Forms\CuratorPicker::make('photo_ids')->label('Photos for this day')->multiple()->columnSpanFull(),
            Repeater::make('videos')->label('YouTube videos')->columnSpanFull()->defaultItems(0)->addActionLabel('Add video')->reorderable()
                ->helperText('One row per video: paste the code or the full YouTube link. The thumbnails are taken from YouTube and show with a play icon after the photos.')
                ->table([
                    TableColumn::make('Video code or link')->width('320px'),
                    TableColumn::make('Label'),
                ])->schema([
                    TextInput::make('code')->required()->placeholder('55N4r6l9mvA')->maxLength(200)
                        ->dehydrateStateUsing(fn (?string $state) => $state && preg_match('~(?:v=|youtu\.be/|embed/|shorts/)([\w-]{11})~', $state, $m) ? $m[1] : ($state ? trim($state) : null))
                        ->rule('regex:~^(?:[\w-]{11}|https?://\S+)$~'),
                    TextInput::make('title')->placeholder('Flight to Lukla and the trail to Phakding')->maxLength(150),
                ]),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->paginated([25, 50, 100])
            ->columns([
                TextColumn::make('day_no')->label('Day')->sortable(),
                TextColumn::make('title')->searchable()->limit(80),
                TextColumn::make('photos')->label('Photos')->state(fn ($record) => count($record->photos ?? []))
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }
}
