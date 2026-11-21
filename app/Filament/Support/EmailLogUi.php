<?php

namespace App\Filament\Support;

use App\Jobs\SendEmailLog;
use App\Models\EmailLog;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Collection;

/** Columns and actions shared by the Email log screen and the "Emails" tab of an entry. */
class EmailLogUi
{
    public static function statusColumn(): TextColumn
    {
        return TextColumn::make('status')->badge()->sortable()
            ->color(fn ($state) => match ($state) { 'sent' => 'success', 'failed' => 'danger', default => 'warning' })
            ->formatStateUsing(fn ($state) => ucfirst($state));
    }

    public static function viewAction(): ViewAction
    {
        return ViewAction::make()->label('View email')->modalHeading(fn (EmailLog $record) => $record->subject)->modalWidth('4xl')
            ->schema(fn (Schema $schema) => self::infolist($schema))->modalSubmitAction(false)->modalCancelActionLabel('Close');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Delivery')->columns(3)->schema([
                TextEntry::make('to_email')->label('To')->copyable(),
                TextEntry::make('reply_to')->label('Reply-to')->placeholder('—'),
                TextEntry::make('status')->badge()->formatStateUsing(fn ($state) => ucfirst($state))
                    ->color(fn ($state) => match ($state) { 'sent' => 'success', 'failed' => 'danger', default => 'warning' }),
                TextEntry::make('sent_at')->dateTime()->placeholder('Not sent yet'),
                TextEntry::make('attempts'),
                TextEntry::make('mailer')->placeholder('—'),
                TextEntry::make('error')->columnSpanFull()->color('danger')->visible(fn ($record) => filled($record->error)),
            ]),
            Section::make('What was sent')->schema([
                ViewEntry::make('body_html')->hiddenLabel()->view('filament.email-preview'),
            ]),
        ]);
    }

    public static function resendAction(): Action
    {
        return Action::make('resend')->label('Resend')->icon('heroicon-o-arrow-path')->color('gray')->requiresConfirmation()
            ->modalHeading('Send this email again?')->modalDescription('The same message goes to the same address, and the result is added to the log.')
            ->action(function (EmailLog $record) {
                SendEmailLog::dispatchSync($record->id, force: true);
                $record->refresh();
                Notification::make()->title($record->status === 'sent' ? 'Email sent again' : 'Sending failed: '.$record->error)->{$record->status === 'sent' ? 'success' : 'danger'}()->send();
            });
    }

    public static function resendBulk(): BulkAction
    {
        return BulkAction::make('resend')->label('Resend selected')->icon('heroicon-o-arrow-path')->requiresConfirmation()
            ->action(function (Collection $records) {
                $records->each(fn (EmailLog $l) => SendEmailLog::dispatchSync($l->id, force: true));
                Notification::make()->title($records->count().' emails processed. See the status column.')->success()->send();
            });
    }
}
