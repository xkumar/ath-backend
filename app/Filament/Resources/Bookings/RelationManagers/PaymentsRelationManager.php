<?php

namespace App\Filament\Resources\Bookings\RelationManagers;

use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\Payments\PaymentResource as P;
use Filament\Actions\ViewAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'Payments';

    public function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')->paginated(false)
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('M j, Y H:i'),
                TextColumn::make('reference')->copyable(),
                TextColumn::make('kind')->formatStateUsing(fn ($state) => \App\Support\Options::PAYMENT_KIND[$state] ?? $state),
                TextColumn::make('status')->badge()->color(fn ($state) => P::COLORS[$state] ?? 'gray')->formatStateUsing(fn ($state) => \App\Support\Options::PAYMENT_STATUS[$state] ?? $state),
                TextColumn::make('provider')->badge()->color('gray'),
                TextColumn::make('amount_cents')->label('Counts toward trip')->formatStateUsing(fn ($s) => P::usd($s))->alignEnd(),
                TextColumn::make('fee_cents')->label('Fee')->formatStateUsing(fn ($s) => P::usd($s))->alignEnd(),
                TextColumn::make('total_cents')->label('Charged')->formatStateUsing(fn ($s) => P::usd($s))->alignEnd()->weight('semibold'),
                TextColumn::make('failure_reason')->color('danger')->placeholder('')->limit(40),
            ])
            ->recordUrl(fn ($record) => PaymentResource::getUrl('view', ['record' => $record]))
            ->recordActions([ViewAction::make()->label('Open')->url(fn ($record) => PaymentResource::getUrl('view', ['record' => $record]))]);
    }
}
