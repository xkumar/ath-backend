<?php

namespace App\Filament\Resources\Payments;

use App\Filament\Resources\Bookings\BookingResource;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Resources\Payments\Pages\ViewPayment;
use App\Filament\Resources\Payments\RelationManagers\LogsRelationManager;
use App\Models\Payment;
use App\Support\Options;
use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class PaymentResource extends Resource
{
    protected static ?string $model = Payment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string|UnitEnum|null $navigationGroup = 'Bookings';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'reference';

    public const COLORS = ['initiated' => 'warning', 'authorised' => 'info', 'captured' => 'success', 'failed' => 'danger', 'refunded' => 'gray'];

    public static function usd(?int $cents): string
    {
        return 'USD '.number_format(($cents ?? 0) / 100, 2);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = Payment::where('needs_review', true)->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Payments that need a staff review';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('booking'))
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn ($record) => static::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('M j, Y H:i')->sortable(),
                TextColumn::make('reference')->searchable()->copyable()->weight('semibold'),
                TextColumn::make('status')->badge()->color(fn ($state) => self::COLORS[$state] ?? 'gray')->formatStateUsing(fn ($state) => Options::PAYMENT_STATUS[$state] ?? $state)->sortable(),
                TextColumn::make('needs_review')->label('')->badge()->state(fn ($record) => $record->needs_review ? 'Needs review' : null)->color('danger'),
                TextColumn::make('payer_name')->label('Payer')->searchable(),
                TextColumn::make('purpose')->label('Paying for')->searchable()->limit(40)->tooltip(fn ($record) => $record->purpose),
                TextColumn::make('booking.reference')->label('Booking')->placeholder('None')->searchable()
                    ->url(fn ($record) => $record->booking_id ? BookingResource::getUrl('view', ['record' => $record->booking_id]) : null),
                TextColumn::make('kind')->formatStateUsing(fn ($state) => Options::PAYMENT_KIND[$state] ?? $state)->toggleable(),
                TextColumn::make('provider')->badge()->color('gray')->toggleable(),
                TextColumn::make('amount_cents')->label('Counts toward trip')->formatStateUsing(fn ($s) => self::usd($s))->alignEnd()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('fee_cents')->label('Fee')->formatStateUsing(fn ($s) => self::usd($s))->alignEnd()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('total_cents')->label('Charged')->formatStateUsing(fn ($s) => self::usd($s))->alignEnd()->weight('semibold'),
            ])
            ->filters([
                SelectFilter::make('status')->options(Options::PAYMENT_STATUS)->multiple(),
                SelectFilter::make('kind')->label('Type')->options(Options::PAYMENT_KIND),
                SelectFilter::make('provider')->options(['hbl' => 'HBL', 'mock' => 'Mock bank', 'offline' => 'Recorded by staff']),
                Filter::make('review')->label('Needs review')->toggle()->query(fn ($query) => $query->where('needs_review', true)),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $usd = fn ($s) => self::usd((int) $s);

        return $schema->columns(1)->components([
            Section::make('Payment')->columns(4)->schema([
                TextEntry::make('reference')->copyable()->weight('semibold'),
                TextEntry::make('status')->badge()->color(fn ($state) => self::COLORS[$state] ?? 'gray')->formatStateUsing(fn ($state) => Options::PAYMENT_STATUS[$state] ?? $state),
                TextEntry::make('kind')->formatStateUsing(fn ($state) => Options::PAYMENT_KIND[$state] ?? $state),
                TextEntry::make('provider')->badge()->color('gray'),
                TextEntry::make('amount_cents')->label('Counts toward trip')->formatStateUsing($usd),
                TextEntry::make('fee_cents')->label('Processing fee')->formatStateUsing($usd),
                TextEntry::make('total_cents')->label('Charged to the customer')->formatStateUsing($usd)->weight('semibold'),
                TextEntry::make('provider_ref')->label('Bank reference')->placeholder('—')->copyable(),
                TextEntry::make('purpose')->label('Paying for')->placeholder('—')->columnSpanFull(),
                TextEntry::make('failure_reason')->color('danger')->placeholder('—')->columnSpanFull(),
                TextEntry::make('note')->label('Remarks / note')->placeholder('—')->columnSpanFull()->color(fn ($record) => $record->needs_review ? 'danger' : null)->html()->formatStateUsing(fn ($state) => nl2br(e((string) $state))),
            ]),
            Section::make('Who paid')->columns(4)->schema([
                TextEntry::make('payer_name')->placeholder('—'),
                TextEntry::make('payer_email')->placeholder('—')->copyable(),
                TextEntry::make('payer_phone')->placeholder('—'),
                TextEntry::make('payer_country')->placeholder('—'),
                TextEntry::make('booking.reference')->label('Booking')->placeholder('None')
                    ->url(fn ($record) => $record->booking_id ? BookingResource::getUrl('view', ['record' => $record->booking_id]) : null),
            ]),
            Section::make('Timeline')->columns(4)->schema([
                TextEntry::make('created_at')->label('Started')->dateTime('M j, Y H:i:s'),
                TextEntry::make('callback_at')->label('Bank callback received')->dateTime('M j, Y H:i:s')->placeholder('Not received'),
                TextEntry::make('paid_at')->label('Paid')->dateTime('M j, Y H:i:s')->placeholder('—'),
                TextEntry::make('last_inquiry_at')->label('Last asked the bank')->dateTime('M j, Y H:i:s')->placeholder('Never')
                    ->helperText(fn ($record) => $record->inquiry_attempts ? $record->inquiry_attempts.' time(s)' : null),
            ]),
        ]);
    }

    public static function getRelations(): array
    {
        return [LogsRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => ListPayments::route('/'), 'view' => ViewPayment::route('/{record}')];
    }
}
