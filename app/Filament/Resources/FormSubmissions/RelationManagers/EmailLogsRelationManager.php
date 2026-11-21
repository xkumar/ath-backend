<?php

namespace App\Filament\Resources\FormSubmissions\RelationManagers;

use App\Filament\Support\EmailLogUi;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class EmailLogsRelationManager extends RelationManager
{
    protected static string $relationship = 'emailLogs';

    protected static ?string $title = 'Emails sent for this entry';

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
                TextColumn::make('to_email')->label('To'),
                TextColumn::make('subject')->limit(60),
                TextColumn::make('error')->limit(50)->color('danger'),
            ])
            ->recordActions([EmailLogUi::viewAction(), EmailLogUi::resendAction()]);
    }
}
