<?php

namespace App\Filament\Resources\Bookings\RelationManagers;

use App\Filament\Support\EmailLogUi;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class EmailsRelationManager extends RelationManager
{
    protected static string $relationship = 'emailLogs';

    protected static ?string $title = 'Emails';

    public function infolist(Schema $schema): Schema
    {
        return EmailLogUi::infolist($schema);
    }

    public function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')->paginated(false)
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('M j, Y H:i'),
                EmailLogUi::statusColumn(),
                TextColumn::make('kind')->formatStateUsing(fn ($s) => ['booking_paid' => 'Receipt to customer', 'staff_booking_paid' => 'Alert to staff', 'payment_failed' => 'Payment failed (to customer)', 'staff_payment_failed' => 'Payment failed (to staff)', 'test' => 'Test'][$s] ?? $s),
                TextColumn::make('to_email')->label('To'),
                TextColumn::make('error')->limit(50)->color('danger'),
            ])
            ->recordActions([EmailLogUi::viewAction(), EmailLogUi::resendAction()]);
    }
}
