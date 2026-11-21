<?php

namespace App\Filament\Resources\Payments\Pages;

use App\Filament\Resources\Bookings\BookingResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Payments\Gateway;
use App\Payments\PaymentProcessor;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewPayment extends ViewRecord
{
    protected static string $resource = PaymentResource::class;

    public function getTitle(): string
    {
        return 'Payment '.$this->record->reference;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('booking')->label('Open booking')->icon('heroicon-o-ticket')->color('gray')->visible(fn () => $this->record->booking_id)
                ->url(fn () => BookingResource::getUrl('view', ['record' => $this->record->booking_id])),
            Action::make('inquire')->label('Ask the bank now')->icon('heroicon-o-arrow-path')
                ->visible(fn () => $this->record->status === 'initiated' && $this->record->provider !== 'offline')
                ->requiresConfirmation()->modalDescription('Checks with the bank what happened to this payment and updates it.')
                ->action(function (Gateway $gateway, PaymentProcessor $processor) {
                    try {
                        $this->record->increment('inquiry_attempts');
                        $this->record->update(['last_inquiry_at' => now()]);
                        $changed = $processor->apply($gateway->inquire($this->record), 'inquiry');
                    } catch (\Throwable $e) {
                        report($e);
                        Notification::make()->title('Could not reach the bank')->body($e->getMessage())->danger()->send();

                        return;
                    }
                    $this->record->refresh();
                    Notification::make()->title($changed ? 'Updated: '.$this->record->status : 'The bank has no final result yet')->{$changed ? 'success' : 'warning'}()->send();
                }),
            Action::make('reviewed')->label('Mark as reviewed')->icon('heroicon-o-check-badge')->color('gray')->visible(fn () => $this->record->needs_review)
                ->action(function () {
                    $this->record->update(['needs_review' => false]);
                    $this->record->booking?->events()->create(['user_id' => auth()->id(), 'event' => 'note', 'data' => ['note' => 'Payment '.$this->record->reference.' reviewed by staff']]);
                    Notification::make()->title('Marked as reviewed')->success()->send();
                }),
        ];
    }
}
