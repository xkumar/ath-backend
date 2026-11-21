<?php

namespace App\Filament\Resources\Payments\RelationManagers;

use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class LogsRelationManager extends RelationManager
{
    protected static string $relationship = 'logs';

    protected static ?string $title = 'Bank messages';

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('created_at')->dateTime('M j, Y H:i:s'),
            TextEntry::make('direction'),
            TextEntry::make('http_status')->label('HTTP status')->placeholder('—'),
            TextEntry::make('payload')->state(fn ($record) => json_encode($record->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES))->columnSpanFull()->extraAttributes(['class' => 'whitespace-pre font-mono text-xs']),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')->paginated(false)
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('M j, Y H:i:s'),
                TextColumn::make('direction')->badge()->color(fn ($s) => ['request' => 'info', 'response' => 'gray', 'callback' => 'success'][$s] ?? 'gray')
                    ->formatStateUsing(fn ($s) => ['request' => 'We sent', 'response' => 'Bank replied', 'callback' => 'Bank callback'][$s] ?? $s),
                TextColumn::make('http_status')->label('HTTP')->placeholder('—'),
                TextColumn::make('summary')->state(fn ($record) => collect($record->payload ?? [])->map(fn ($v, $k) => $k.': '.(is_scalar($v) ? $v : json_encode($v)))->implode('  ·  '))->limit(90),
            ])
            ->recordActions([ViewAction::make()->label('Details')->modalWidth('3xl')]);
    }
}
