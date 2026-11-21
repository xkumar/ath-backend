<?php

namespace App\Filament\Resources\Departures\Schemas;

use App\Support\Options;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class DepartureForm
{
    public static function configure(Schema $schema, bool $withTrip = true): Schema
    {
        return $schema->columns(2)->components([
            ...($withTrip ? [Select::make('trip_id')->relationship('trip', 'title')->required()->searchable()->preload()->columnSpanFull()] : []),
            DatePicker::make('start_date')->required()->native(false),
            DatePicker::make('end_date')->required()->native(false)->afterOrEqual('start_date'),
            TextInput::make('capacity')->label('Seat limit')->numeric()->default(0)->minValue(0)->helperText('Leave empty or 0 for no limit: anyone can book any number of seats. A number stops bookings once that many seats are paid for.'),
            TextInput::make('seats_booked')->numeric()->required()->default(0)->minValue(0),
            Select::make('status')->options(Options::DEPARTURE_STATUS)->required()->default('available'),
            TextInput::make('status_text')->label('Text under the status')->placeholder('Only 4 spaces left')->maxLength(120)->helperText('Optional. Shown under the status on the trip page. Limited shows "Only N spaces left" when this is empty.'),
            Select::make('kind')->options(Options::DEPARTURE_KIND)->required()->default('group'),
            TextInput::make('price_override_cents')->label('Custom Price per person')->prefix('USD')->numeric()
                ->formatStateUsing(fn ($state) => $state === null ? null : $state / 100)
                ->dehydrateStateUsing(fn ($state) => $state === null || $state === '' ? null : (int) round($state * 100))
                ->helperText('Leave empty to use the trip price tiers.'),
            TextInput::make('wetravel_departure_ref')->label('WeTravel departure ID')->helperText('Only for trips booked through WeTravel.'),
        ]);
    }
}
