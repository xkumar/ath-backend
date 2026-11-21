<?php

namespace App\Filament\Resources\Bookings\Pages;

use App\Filament\Resources\Bookings\BookingResource;
use App\Payments\BookingActions;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;

class ViewBooking extends ViewRecord
{
    protected static string $resource = BookingResource::class;

    public function getTitle(): string
    {
        return 'Booking '.$this->record->reference.' · '.$this->record->lead_name;
    }

    private function open(): bool
    {
        return ! in_array($this->record->status, ['cancelled', 'refunded'], true);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reply')->label('Email traveler')->icon('heroicon-o-envelope')->color('gray')
                ->url(fn () => 'mailto:'.$this->record->lead_email.'?subject='.rawurlencode('Your booking '.$this->record->reference), shouldOpenInNewTab: true),
            Action::make('offline')->label('Record a payment')->icon('heroicon-o-banknotes')
                ->visible(fn () => $this->open() && $this->record->paid_cents < $this->record->total_cents)
                ->modalHeading('Record a payment taken outside the website')
                ->modalDescription(fn () => 'Balance due: USD '.number_format(max(0, $this->record->total_cents - $this->record->paid_cents) / 100, 2))
                ->schema([
                    TextInput::make('amount')->label('Amount')->numeric()->prefix('USD')->required()->minValue(0.01)
                        ->default(fn () => max(0, $this->record->total_cents - $this->record->paid_cents) / 100),
                    Select::make('method')->options(['Cash in Kathmandu' => 'Cash in Kathmandu', 'Card in Kathmandu' => 'Card in Kathmandu', 'Bank transfer' => 'Bank transfer', 'Other' => 'Other'])->required()->default('Cash in Kathmandu'),
                    Textarea::make('note')->rows(2),
                ])
                ->action(function (array $data) {
                    try {
                        BookingActions::recordOfflinePayment($this->record, (int) round($data['amount'] * 100), $data['method'], $data['note'] ?? null, auth()->id());
                    } catch (ValidationException $e) {
                        Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();

                        return;
                    }
                    $this->record->refresh();
                    Notification::make()->title('Payment recorded')->success()->send();
                }),
            Action::make('note')->label('Add a note')->icon('heroicon-o-pencil-square')->color('gray')
                ->schema([Textarea::make('note')->required()->rows(3)])
                ->action(function (array $data) {
                    BookingActions::addNote($this->record, $data['note'], auth()->id());
                    Notification::make()->title('Note added to the activity log')->success()->send();
                }),
            Action::make('cancel')->label('Cancel booking')->icon('heroicon-o-x-circle')->color('danger')->visible(fn () => $this->open())
                ->requiresConfirmation()->modalHeading('Cancel this booking?')
                ->modalDescription('The seats are released. Any money already paid stays recorded: mark the booking as refunded once the refund is made in the HBL portal.')
                ->schema([Textarea::make('reason')->rows(2)])
                ->action(function (array $data) {
                    BookingActions::cancel($this->record, $data['reason'] ?? null, auth()->id());
                    $this->record->refresh();
                    Notification::make()->title('Booking cancelled')->success()->send();
                }),
            Action::make('refunded')->label('Mark as refunded')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                ->visible(fn () => $this->record->status !== 'refunded' && $this->record->paid_cents > 0)
                ->requiresConfirmation()->modalHeading('Mark this booking as refunded?')
                ->modalDescription('This only records it here. Make the refund itself in the HBL portal first.')
                ->schema([Textarea::make('note')->label('Note (amount, date)')->rows(2)])
                ->action(function (array $data) {
                    BookingActions::markRefunded($this->record, $data['note'] ?? null, auth()->id());
                    $this->record->refresh();
                    Notification::make()->title('Marked as refunded')->success()->send();
                }),
        ];
    }
}
