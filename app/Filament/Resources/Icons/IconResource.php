<?php

namespace App\Filament\Resources\Icons;

use App\Filament\Resources\Icons\Pages\ManageIcons;
use App\Models\Icon;
use App\Support\IconRegistry;
use App\Support\SvgSanitizer;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use UnitEnum;

/** Website > Icons: every icon of the site with its name, where it is used, and a way to add or replace one by uploading an SVG. */
class IconResource extends Resource
{
    protected static ?string $model = Icon::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = 'Website';

    protected static ?int $navigationSort = 9;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('set')->label('Group (optional)')->options(IconRegistry::SETS)->default('custom')->native(false)->live()
                ->helperText('Only sorts the list and starts the icon\'s name. Leave it on "Other" unless this icon is for the activity pictures (group "Itinerary activity types"), which are chosen from that group.')
                ->disabled(fn (?Icon $record) => $record?->is_builtin)->dehydratedWhenHidden()->afterStateHydrated(fn (Select $c, $state) => $state ?: $c->state('custom')),
            TextInput::make('name')->required()->maxLength(60)->disabled(fn (?Icon $record) => $record?->is_builtin)
                ->regex('/^[a-z0-9]+(-[a-z0-9]+)*$/')->validationMessages(['regex' => 'Use lowercase letters, numbers and single dashes, like tent-camp.'])
                ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule, Get $get) => $rule->where('set', $get('set')))
                ->helperText(fn (Get $get) => 'The name the site uses: "'.($get('set') ?: 'custom').'-'.($get('name') ?: 'name').'". Lowercase letters, numbers and dashes.'),
            TextInput::make('label')->label('Name shown in lists')->required()->maxLength(120)->columnSpanFull(),
            FileUpload::make('svg_file')->label('Upload an SVG file')->acceptedFileTypes(['image/svg+xml', 'text/xml', 'application/xml', 'text/plain', '.svg'])->maxSize(60)->dehydrated(false)->storeFiles(false)->columnSpanFull()
                ->helperText('Draw it in a 24 x 24 box. One-colour icons should use currentColor so they follow the page colours; coloured illustrations keep their own colours.')
                ->afterStateUpdated(function ($state, Set $set) {
                    $file = is_array($state) ? reset($state) : $state;
                    if ($file instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile) {
                        $set('svg', (string) @file_get_contents($file->getRealPath()));
                    }
                }),
            Textarea::make('svg')->label('or paste the SVG')->rows(8)->required()->columnSpanFull()->extraInputAttributes(['style' => 'font-family:ui-monospace,monospace;font-size:12px'])
                ->helperText('Only drawing shapes are kept. Scripts, links, images and styles are removed for safety.')
                ->live(onBlur: true),
            \Filament\Forms\Components\Placeholder::make('preview')->label('Preview')->columnSpanFull()->content(function (Get $get) {
                try {
                    $c = SvgSanitizer::clean((string) $get('svg'));
                } catch (\Throwable) {
                    return 'Paste or upload an SVG to see it here.';
                }
                $svg = fn (int $px, string $extra = '') => '<svg viewBox="'.e($c['view_box']).'" width="'.$px.'" height="'.$px.'" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" '.$extra.'>'.$c['body'].'</svg>';

                return new HtmlString('<div style="display:flex;gap:24px;align-items:center">'.$svg(24).$svg(40).$svg(64).'</div>');
            }),
        ]);
    }

    /** From the form's SVG to the columns of the icon. */
    public static function prepare(array $data): array
    {
        try {
            $clean = SvgSanitizer::clean((string) ($data['svg'] ?? ''));
        } catch (\Illuminate\Validation\ValidationException $e) {
            // say why, instead of the form just doing nothing
            Notification::make()->danger()->title('This icon was not saved')->body(collect($e->errors())->flatten()->first())->send();

            throw new \Filament\Support\Exceptions\Halt();
        }
        unset($data['svg'], $data['svg_file']);
        if (array_key_exists('set', $data) && ! $data['set']) {
            $data['set'] = 'custom';
        }

        return $data + ['view_box' => $clean['view_box'], 'body' => $clean['body']];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('set')
            ->columns([
                TextColumn::make('preview')->label('')->html()->state(fn (Icon $r) => new HtmlString($r->svg('width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"'))),
                TextColumn::make('name')->label('Icon name')->formatStateUsing(fn ($state, Icon $r) => $r->getKeyNameForPage())->fontFamily('mono')->searchable(['name', 'set'])->copyable()->copyMessage('Name copied'),
                TextColumn::make('label')->label('Shown as')->searchable(),
                TextColumn::make('set')->label('Used in')->formatStateUsing(fn ($state) => IconRegistry::SETS[$state] ?? $state)->wrap()->sortable(),
                TextColumn::make('is_builtin')->label('Source')->badge()->formatStateUsing(fn ($state) => $state ? 'Built in' : 'Added by you')->color(fn ($state) => $state ? 'gray' : 'success'),
            ])
            ->filters([SelectFilter::make('set')->label('Used in')->options(IconRegistry::SETS)])
            ->recordActions([
                EditAction::make()->mutateRecordDataUsing(fn (array $data, Icon $record) => $data + ['svg' => $record->svg('xmlns="http://www.w3.org/2000/svg"')])->mutateFormDataUsing(fn (array $data) => self::prepare($data)),
                Action::make('reset')->label('Reset to original')->icon('heroicon-o-arrow-uturn-left')->color('gray')->requiresConfirmation()
                    ->visible(fn (Icon $r) => $r->is_builtin && isset(json_decode((string) @file_get_contents(resource_path('icons.json')), true)[$r->getKeyNameForPage()]))
                    ->action(function (Icon $r) {
                        $o = json_decode((string) file_get_contents(resource_path('icons.json')), true)[$r->getKeyNameForPage()];
                        $r->update(['label' => $o['label'], 'view_box' => $o['viewBox'], 'body' => $o['body']]);
                        Notification::make()->title('Back to the original icon')->success()->send();
                    }),
                DeleteAction::make()->visible(fn (Icon $r) => ! $r->is_builtin)->modalDescription('Pages that still use this name show no icon. Built-in icons cannot be deleted.'),
            ]);
    }

    public static function createAction(): CreateAction
    {
        return CreateAction::make()->label('Add an icon')->mutateFormDataUsing(fn (array $data) => self::prepare($data + ['set' => 'custom']) + ['is_builtin' => false]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageIcons::route('/')];
    }
}
