<?php

namespace App\Filament\Resources\Bookings\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class EventsRelationManager extends RelationManager
{
    protected static string $relationship = 'events';

    protected static ?string $title = 'Activity';

    public const LABELS = [
        'booking_created' => 'Booking created', 'payment_captured' => 'Payment received', 'payment_failed' => 'Payment failed', 'offline_payment_recorded' => 'Payment recorded by staff',
        'cancelled' => 'Cancelled', 'marked_refunded' => 'Marked as refunded', 'note' => 'Note',
    ];

    public function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')->paginated(false)
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('M j, Y H:i'),
                TextColumn::make('event')->label('What happened')->formatStateUsing(fn ($s) => self::LABELS[$s] ?? $s)->weight('semibold'),
                TextColumn::make('details')->state(function ($record) {
                    $d = $record->data ?? [];

                    return collect([
                        $d['note'] ?? null, $d['reason'] ?? null, isset($d['amount_cents']) ? 'USD '.number_format($d['amount_cents'] / 100, 2) : null,
                        $d['method'] ?? null, $d['payment'] ?? null, isset($d['via']) ? 'via '.$d['via'] : null,
                    ])->filter()->implode(' · ');
                })->wrap(),
                TextColumn::make('user.name')->label('By')->placeholder('System'),
            ]);
    }
}
