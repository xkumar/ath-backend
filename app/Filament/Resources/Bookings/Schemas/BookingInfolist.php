<?php

namespace App\Filament\Resources\Bookings\Schemas;

use App\Filament\Resources\Bookings\Tables\BookingsTable;
use App\Support\Options;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class BookingInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $usd = fn ($state) => BookingsTable::usd((int) $state);

        return $schema->columns(1)->components([
            Section::make('Booking')->columns(4)->schema([
                TextEntry::make('reference')->copyable()->weight('semibold'),
                TextEntry::make('status')->badge()->color(fn ($state, $record) => $record->requiresFollowUp() ? 'danger' : (BookingsTable::COLORS[$state] ?? 'gray'))
                    ->formatStateUsing(fn ($state, $record) => $record->requiresFollowUp() ? 'Payment failed: contact the customer' : (Options::BOOKING_STATUS[$state] ?? $state)),
                TextEntry::make('created_at')->label('Booked')->dateTime('M j, Y H:i'),
                TextEntry::make('provider')->badge()->color('gray'),
                TextEntry::make('snapshot.trip')->label('Trip'),
                TextEntry::make('dates')->label('Dates')->state(fn ($record) => \Carbon\Carbon::parse($record->snapshot['start'])->format('M j, Y').' to '.\Carbon\Carbon::parse($record->snapshot['end'])->format('M j, Y')),
                TextEntry::make('pax')->label('Travelers'),
                TextEntry::make('source')->label('How they found us')->placeholder('—'),
                TextEntry::make('notes')->label('Notes from the traveler')->placeholder('—')->columnSpanFull()->html()->formatStateUsing(fn ($state) => nl2br(e((string) $state))),
            ]),
            Section::make('Money')->columns(5)->schema([
                TextEntry::make('total_cents')->label('Trip total')->formatStateUsing($usd),
                TextEntry::make('discount_cents')->label(fn ($record) => $record->promo_code ? 'Discount ('.$record->promo_code.')' : 'Discount')->formatStateUsing($usd),
                TextEntry::make('deposit_cents')->label('Deposit due')->formatStateUsing($usd),
                TextEntry::make('paid_cents')->label('Paid so far')->formatStateUsing($usd)->color('success'),
                TextEntry::make('balance')->label('Balance due')->state(fn ($record) => in_array($record->status, ['cancelled', 'refunded'], true) ? 0 : max(0, $record->total_cents - $record->paid_cents))->formatStateUsing($usd)->weight('semibold'),
            ]),
            Section::make('Travelers')->schema([
                RepeatableEntry::make('travelers')->hiddenLabel()->contained(true)->columns(['default' => 2, 'md' => 4])->schema([
                    TextEntry::make('name')->weight('semibold')->suffix(fn ($record) => $record->is_lead ? ' (lead)' : ''),
                    TextEntry::make('email')->copyable()->placeholder('—'),
                    TextEntry::make('phone')->copyable()->placeholder('—'),
                    TextEntry::make('gender')->placeholder('—'),
                    TextEntry::make('nationality')->placeholder('—'),
                    TextEntry::make('date_of_birth')->label('Date of birth')->placeholder('—'),
                    TextEntry::make('passport_number')->label('Passport number')->copyable()->placeholder('—'),
                ]),
            ]),
            Section::make('Add-ons')->visible(fn ($record) => $record->addons()->exists())->schema([
                RepeatableEntry::make('addons')->hiddenLabel()->columns(3)->schema([
                    TextEntry::make('name'),
                    TextEntry::make('qty')->label('Quantity'),
                    TextEntry::make('unit_price_cents')->label('Unit price')->formatStateUsing($usd),
                ]),
            ]),
            Section::make('Agreed to terms')->collapsed()->columns(2)->schema([
                TextEntry::make('terms_accepted_at')->dateTime('M j, Y H:i')->placeholder('—'),
                TextEntry::make('terms_accepted_ip')->label('IP address')->placeholder('—'),
            ]),
        ]);
    }
}
