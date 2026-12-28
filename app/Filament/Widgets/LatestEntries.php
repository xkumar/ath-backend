<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\FormSubmissions\FormSubmissionResource;
use App\Models\FormSubmission;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class LatestEntries extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Latest entries';   // newsletter sign-ups are left out: they are not enquiries

    public function table(Table $table): Table
    {
        return $table
            ->query(FormSubmission::query()->where('is_spam', false)->whereDoesntHave('form', fn ($f) => $f->where('slug', 'newsletter'))->with(['form', 'trip'])->latest())
            ->paginated(false)->defaultPaginationPageOption(8)
            ->modifyQueryUsing(fn ($query) => $query->limit(8))
            ->recordUrl(fn ($record) => FormSubmissionResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('is_read')->label('')->badge()->state(fn ($record) => $record->is_read ? 'Read' : 'New')->color(fn ($state) => $state === 'New' ? 'warning' : 'gray'),
                TextColumn::make('created_at')->label('Received')->since(),
                TextColumn::make('form.name')->label('Form'),
                TextColumn::make('name')->weight('semibold'),
                TextColumn::make('email'),
                TextColumn::make('trip.title')->label('Trip')->placeholder('—')->limit(30),
            ]);
    }
}
