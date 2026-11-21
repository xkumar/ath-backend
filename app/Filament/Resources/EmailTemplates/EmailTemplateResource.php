<?php

namespace App\Filament\Resources\EmailTemplates;

use App\Filament\Resources\EmailTemplates\Pages\EditEmailTemplate;
use App\Filament\Resources\EmailTemplates\Pages\ListEmailTemplates;
use App\Models\EmailTemplate;
use App\Payments\EmailDefaults;
use BackedEnum;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** The booking and payment emails: subject, recipients and wording are editable here. */
class EmailTemplateResource extends Resource
{
    protected static ?string $model = EmailTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelopeOpen;

    protected static string|UnitEnum|null $navigationGroup = 'Bookings';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Booking emails';

    protected static ?string $modelLabel = 'booking email';

    protected static ?string $pluralModelLabel = 'booking emails';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    /** Makes sure all three emails exist, so the list is never empty on a fresh install. */
    public static function ensureAll(): void
    {
        foreach (EmailDefaults::KEYS as $k) {
            EmailTemplate::forKey($k);
        }
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Who gets it and when')->columns(2)->schema([
                TextInput::make('name')->disabled()->dehydrated(false),
                Toggle::make('is_active')->label('Send this email')->inline(false),
                Text::make(fn ($record) => $record?->description)->columnSpanFull(),
                TextInput::make('to')->label('To')->required()->helperText('Addresses separated by commas. {email} is the lead traveler. {admin_email} is the team address from Ace settings.'),
                TextInput::make('reply_to')->label('Reply-to')->helperText('Where a reply goes. Leave empty for none.'),
            ]),
            Section::make('Message')->schema([
                TextInput::make('subject')->required()->maxLength(250),
                RichEditor::make('body')->required()->label('Email text')->extraInputAttributes(['style' => 'min-height:22rem'])
                    ->helperText('Type a merge tag like {trip} anywhere. Sections such as {all_details} become full tables of every detail.'),
            ]),
            Section::make('Merge tags you can use')->collapsed()->schema([
                \Filament\Schemas\Components\View::make('filament.email-tag-help'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(function ($query) {
            self::ensureAll();

            return $query->orderByRaw("FIELD(`key`, 'booking_paid', 'staff_booking_paid', 'payment_failed', 'staff_payment_failed')");
        })->paginated(false)->columns([
            TextColumn::make('name')->weight('semibold')->description(fn ($record) => $record->description)->wrap(),
            TextColumn::make('audience')->badge()->formatStateUsing(fn ($s) => $s === 'staff' ? 'To your team' : 'To the traveler')->color(fn ($s) => $s === 'staff' ? 'info' : 'success'),
            TextColumn::make('to')->label('Sent to')->limit(40),
            TextColumn::make('subject')->limit(60),
            IconColumn::make('is_active')->boolean()->label('On'),
            TextColumn::make('updated_at')->label('Edited')->since(),
        ])->recordUrl(fn ($record) => static::getUrl('edit', ['record' => $record]));
    }

    public static function getPages(): array
    {
        return ['index' => ListEmailTemplates::route('/'), 'edit' => EditEmailTemplate::route('/{record}/edit')];
    }
}
