<?php

namespace App\Filament\Resources\Bookings\Tables;

use App\Filament\Resources\Bookings\BookingResource;
use App\Support\Options;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class BookingsTable
{
    public const COLORS = ['pending' => 'warning', 'deposit_paid' => 'info', 'balance_paid' => 'success', 'cancelled' => 'gray', 'refunded' => 'gray'];

    public static function usd(?int $cents): string
    {
        return 'USD '.number_format(($cents ?? 0) / 100, 2);
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['trip', 'departure', 'payments']))
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn ($record) => BookingResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('reference')->searchable()->weight('semibold')->copyable(),
                TextColumn::make('status')->badge()->color(fn ($state, $record) => $record->requiresFollowUp() ? 'danger' : (self::COLORS[$state] ?? 'gray'))
                    ->formatStateUsing(fn ($state, $record) => $record->requiresFollowUp() ? 'Payment failed: contact' : (Options::BOOKING_STATUS[$state] ?? $state))->sortable(),
                TextColumn::make('lead_name')->label('Lead traveler')->searchable(),
                TextColumn::make('lead_email')->label('Email')->searchable()->copyable()->toggleable(),
                TextColumn::make('trip.title')->label('Trip')->limit(32)->searchable(),
                TextColumn::make('departure.start_date')->label('Departs')->date('M j, Y')->sortable()->description(fn ($record) => $record->departure?->kind === 'private' ? 'Private trip' : null),
                TextColumn::make('pax')->label('Travelers')->alignCenter(),
                TextColumn::make('total_cents')->label('Total')->formatStateUsing(fn ($state) => self::usd($state))->alignEnd(),
                TextColumn::make('paid_cents')->label('Paid')->formatStateUsing(fn ($state) => self::usd($state))->alignEnd(),
                TextColumn::make('balance')->label('Balance due')->state(fn ($record) => in_array($record->status, ['cancelled', 'refunded'], true) ? 0 : max(0, $record->total_cents - $record->paid_cents))
                    ->formatStateUsing(fn ($state) => self::usd($state))->alignEnd()->color(fn ($state) => $state > 0 ? 'warning' : 'success'),
                TextColumn::make('provider')->badge()->color('gray')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Booked')->dateTime('M j, Y H:i')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(Options::BOOKING_STATUS)->multiple(),
                Filter::make('follow_up')->label('Payment failed: contact the customer')->toggle()->query(fn ($query) => $query->requiresFollowUp()),
                SelectFilter::make('trip_id')->label('Trip')->relationship('trip', 'title')->searchable()->preload(),
                Filter::make('balance_due')->label('Balance still due')->toggle()
                    ->query(fn ($query) => $query->whereIn('status', ['deposit_paid'])->whereColumn('paid_cents', '<', 'total_cents')),
                Filter::make('departing')->schema([DatePicker::make('from')->label('Departing from')->native(false), DatePicker::make('until')->label('Departing until')->native(false)])
                    ->query(fn ($query, array $data) => $query->when($data['from'] ?? null, fn ($q, $v) => $q->whereHas('departure', fn ($x) => $x->whereDate('start_date', '>=', $v)))
                        ->when($data['until'] ?? null, fn ($q, $v) => $q->whereHas('departure', fn ($x) => $x->whereDate('start_date', '<=', $v)))),
            ])
            ->recordActions([ViewAction::make()->label('Open')]);
    }
}
