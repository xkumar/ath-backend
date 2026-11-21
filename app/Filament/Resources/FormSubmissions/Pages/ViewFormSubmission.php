<?php

namespace App\Filament\Resources\FormSubmissions\Pages;

use App\Filament\Resources\FormSubmissions\FormSubmissionResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\ViewRecord;

class ViewFormSubmission extends ViewRecord
{
    protected static string $resource = FormSubmissionResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        if (! $this->record->is_read) {
            $this->record->update(['is_read' => true]);   // opening an entry marks it as read
        }
    }

    public function getTitle(): string
    {
        return 'Entry #'.$this->record->id.($this->record->name ? ' · '.$this->record->name : '');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reply')->label('Reply by email')->icon('heroicon-o-envelope')->color('gray')
                ->visible(fn () => filled($this->record->email))
                ->url(fn () => 'mailto:'.$this->record->email.'?subject='.rawurlencode('Re: your inquiry'), shouldOpenInNewTab: true),
            Action::make('unread')->label('Mark as unread')->color('gray')->icon('heroicon-o-envelope')
                ->action(function () {
                    $this->record->update(['is_read' => false]);
                    $this->redirect(FormSubmissionResource::getUrl('index'));
                }),
            Action::make('spam')->label(fn () => $this->record->is_spam ? 'Not spam' : 'Mark as spam')->icon('heroicon-o-shield-exclamation')->color('warning')
                ->action(function () {
                    $spam = ! $this->record->is_spam;
                    $this->record->update(['is_spam' => $spam, 'status' => $spam ? 'spam' : 'new', 'spam_reason' => $spam ? 'marked as spam by an editor' : null]);
                    $this->refreshFormData(['is_spam', 'status', 'spam_reason']);
                }),
            DeleteAction::make()->successRedirectUrl(FormSubmissionResource::getUrl('index')),
        ];
    }
}
