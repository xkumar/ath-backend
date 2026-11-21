<?php

namespace App\Filament\Resources\FormSubmissions\Tables;

use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

class FormSubmissionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['form', 'trip'])->withCount([
                'emailLogs as emails_sent_count' => fn ($q) => $q->where('status', 'sent'),
                'emailLogs as emails_failed_count' => fn ($q) => $q->where('status', 'failed'),
            ]))
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn ($record) => \App\Filament\Resources\FormSubmissions\FormSubmissionResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('status')->label('')->badge()
                    ->state(fn ($record) => $record->is_spam ? 'Spam' : ($record->is_read ? 'Read' : 'New'))
                    ->color(fn ($state) => match ($state) { 'New' => 'warning', 'Spam' => 'danger', default => 'gray' }),
                TextColumn::make('created_at')->label('Received')->dateTime('M j, Y H:i')->sortable()->since()->tooltip(fn ($record) => $record->created_at->format('M j, Y H:i')),
                TextColumn::make('form.name')->label('Form')->sortable(),
                TextColumn::make('name')->searchable()->weight('semibold'),
                TextColumn::make('email')->searchable()->copyable(),
                TextColumn::make('phone')->toggleable(),
                TextColumn::make('country')->toggleable(),
                TextColumn::make('trip.title')->label('Trip')->placeholder('—')->limit(30)->toggleable(),
                TextColumn::make('emails')->label('Emails')
                    ->state(fn ($record) => $record->emails_failed_count ? 'Failed' : ($record->emails_sent_count ? $record->emails_sent_count.' sent' : '—'))
                    ->badge()->color(fn ($state) => $state === 'Failed' ? 'danger' : ($state === '—' ? 'gray' : 'success')),
            ])
            ->filters([
                SelectFilter::make('form_id')->label('Form')->options(fn () => \App\Models\Form::orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('trip_id')->label('Trip')->relationship('trip', 'title')->searchable()->preload(),
                Filter::make('received')->schema([DatePicker::make('from')->native(false), DatePicker::make('until')->native(false)])
                    ->query(fn ($query, array $data) => $query->when($data['from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))->when($data['until'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))),
            ])
            ->recordActions([ViewAction::make()->label('Open')])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('read')->label('Mark as read')->icon('heroicon-o-envelope-open')->action(fn (Collection $r) => $r->each->update(['is_read' => true])),
                    BulkAction::make('unread')->label('Mark as unread')->icon('heroicon-o-envelope')->action(fn (Collection $r) => $r->each->update(['is_read' => false])),
                    BulkAction::make('spam')->label('Mark as spam')->icon('heroicon-o-shield-exclamation')->color('warning')->requiresConfirmation()
                        ->action(fn (Collection $r) => $r->each->update(['is_spam' => true, 'status' => 'spam', 'spam_reason' => 'marked as spam by an editor'])),
                    BulkAction::make('notspam')->label('Not spam')->icon('heroicon-o-check-badge')
                        ->action(fn (Collection $r) => $r->each->update(['is_spam' => false, 'status' => 'new', 'spam_reason' => null])),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
