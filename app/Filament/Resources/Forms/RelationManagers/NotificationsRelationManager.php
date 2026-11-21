<?php

namespace App\Filament\Resources\Forms\RelationManagers;

use App\Forms\MergeTags;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** The emails sent when someone submits the form: one to the sender, one to your team (add more if needed). */
class NotificationsRelationManager extends RelationManager
{
    protected static string $relationship = 'notifications';

    protected static ?string $title = 'Email notifications';

    public function form(Schema $schema): Schema
    {
        $tags = fn () => 'Merge tags: {all_fields} (every answer), {entry_url}, {form_name}, {date}, {admin_email}, '
            .collect($this->getOwnerRecord()->fields ?? [])->pluck('name')->map(fn ($n) => '{'.$n.'}')->implode(', ');

        return $schema->columns(2)->components([
            TextInput::make('name')->required()->placeholder('Admin notification'),
            Select::make('type')->options(['admin' => 'To your team', 'confirmation' => 'Confirmation to the sender'])->required()->default('admin'),
            TextInput::make('to')->required()->columnSpanFull()
                ->helperText('Email addresses separated by commas. {email} is the sender; {admin_email} is the address from Site settings ('.MergeTags::adminEmail().').'),
            TextInput::make('reply_to')->label('Reply-to')->helperText('Where a reply goes, e.g. {email} so your team can reply to the traveller.'),
            Toggle::make('is_active')->default(true)->label('Send this email')->inline(false),
            TextInput::make('subject')->required()->columnSpanFull()->helperText($tags),
            RichEditor::make('message')->required()->columnSpanFull()->helperText($tags),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->reorderable('sort')->defaultSort('sort')->paginated(false)
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('type')->badge()->formatStateUsing(fn ($state) => $state === 'admin' ? 'To your team' : 'To the sender')->color(fn ($state) => $state === 'admin' ? 'info' : 'success'),
                TextColumn::make('to')->limit(40),
                TextColumn::make('subject')->limit(50),
                IconColumn::make('is_active')->boolean()->label('On'),
            ])
            ->headerActions([CreateAction::make()->label('Add notification')])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }
}
