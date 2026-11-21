<?php

namespace App\Filament\Resources\EmailLogs;

use App\Filament\Resources\EmailLogs\Pages\ManageEmailLogs;
use App\Filament\Support\EmailLogUi;
use App\Models\EmailLog;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class EmailLogResource extends Resource
{
    protected static ?string $model = EmailLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|UnitEnum|null $navigationGroup = 'Forms';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Email log';

    protected static ?string $pluralModelLabel = 'Email log';

    protected static ?string $modelLabel = 'email';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $failed = EmailLog::where('status', 'failed')->where('created_at', '>=', now()->subDays(7))->count();

        return $failed ? (string) $failed : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function infolist(Schema $schema): Schema
    {
        return EmailLogUi::infolist($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('submission.form'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('M j, Y H:i')->sortable(),
                EmailLogUi::statusColumn(),
                TextColumn::make('to_email')->label('To')->searchable()->copyable(),
                TextColumn::make('subject')->searchable()->limit(60),
                TextColumn::make('submission.form.name')->label('Form')->placeholder('—'),
                TextColumn::make('form_submission_id')->label('Entry')->formatStateUsing(fn ($state) => $state ? '#'.$state : '—')
                    ->url(fn ($record) => $record->form_submission_id ? \App\Filament\Resources\FormSubmissions\FormSubmissionResource::getUrl('view', ['record' => $record->form_submission_id]) : null),
                TextColumn::make('attempts')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('error')->limit(50)->color('danger')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(['queued' => 'Queued', 'sent' => 'Sent', 'failed' => 'Failed']),
                Filter::make('today')->label('Today only')->query(fn ($query) => $query->whereDate('created_at', today())),
            ])
            ->recordActions([EmailLogUi::viewAction(), EmailLogUi::resendAction()])
            ->toolbarActions([BulkActionGroup::make([EmailLogUi::resendBulk(), DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageEmailLogs::route('/')];
    }
}
