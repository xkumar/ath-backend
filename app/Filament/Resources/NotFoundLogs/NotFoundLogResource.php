<?php

namespace App\Filament\Resources\NotFoundLogs;

use App\Filament\Resources\NotFoundLogs\Pages\ManageNotFoundLogs;
use App\Models\NotFoundLog;
use App\Models\Redirect;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Website > Broken links: addresses visitors asked for and did not find, most asked first. */
class NotFoundLogResource extends Resource
{
    protected static ?string $model = NotFoundLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLinkSlash;

    protected static string|UnitEnum|null $navigationGroup = 'Website';

    protected static ?int $navigationSort = 9;

    protected static ?string $navigationLabel = 'Broken links';

    protected static ?string $modelLabel = 'broken link';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('hits', 'desc')
            ->columns([
                TextColumn::make('path')->label('Address')->searchable()->copyable(),
                TextColumn::make('hits')->label('Asked')->numeric()->sortable(),
                TextColumn::make('referrer')->label('Came from')->limit(50)->placeholder('direct'),
                TextColumn::make('last_seen_at')->label('Last asked')->since()->sortable(),
            ])
            ->recordActions([
                Action::make('redirect')->label('Create redirect')->icon('heroicon-o-arrow-uturn-right')
                    ->schema(fn (NotFoundLog $record) => [
                        TextInput::make('to_path')->label('Send '.$record->path.' to')->required()->placeholder('/new-page/')
                            ->rules([fn (): Closure => function (string $a, $v, Closure $fail) use ($record) {
                                if (Redirect::wouldLoop($record->path, $v)) {
                                    $fail('This would send visitors round in a circle.');
                                }
                            }]),
                        Select::make('status_code')->label('Type')->options(Redirect::TYPES)->default(301)->native(false),
                    ])
                    ->action(function (NotFoundLog $record, array $data) {
                        Redirect::updateOrCreate(['from_path' => Redirect::normalize($record->path, true)], ['to_path' => $data['to_path'], 'status_code' => $data['status_code'], 'is_active' => true, 'note' => 'Made from a broken link']);
                        $record->delete();
                        Notification::make()->title('Redirect created')->success()->send();
                    }),
                DeleteAction::make()->label('Ignore'),
            ])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()->label('Ignore')])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageNotFoundLogs::route('/')];
    }
}
