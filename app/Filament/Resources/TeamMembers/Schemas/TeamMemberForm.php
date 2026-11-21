<?php

namespace App\Filament\Resources\TeamMembers\Schemas;

use App\Models\Setting;
use App\Models\TeamMember;
use App\Support\IconRegistry;
use Awcodes\Curator\Components\Forms\CuratorPicker;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\{Repeater, RichEditor, Select, Textarea, TextInput, Toggle};
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class TeamMemberForm
{
    private const BULLETS = 'Bulleted lists are shown with green bullets on the website.';

    public static function configure(Schema $schema): Schema
    {
        // every icon of the Icons section, grouped by set, drawn next to its name
        $icons = collect(IconRegistry::all())->reject(fn ($i) => in_array($i['set'], IconRegistry::IMAGE_SETS, true))
            ->groupBy('set', true)->mapWithKeys(fn ($g, $set) => [(IconRegistry::SETS[$set] ?? $set) => $g->map(fn ($i) => IconRegistry::option($i))->all()])->all();

        return $schema->columns(1)->components([
            Section::make('Who')->columns(2)->components([
                TextInput::make('name')->required()->live(onBlur: true)->afterStateUpdated(fn ($state, $set, $get) => $get('slug') ?: $set('slug', Str::slug($state))),
                TextInput::make('slug')->required()->unique(ignoreRecord: true)->helperText('URL: /team/{slug}/'),
                TextInput::make('designation')->helperText('Shown under the name, e.g. "Trekking Guide".'),
                Select::make('categories')->multiple()->live()->options(TeamMember::CATEGORIES)->helperText('A member can be in more than one.'),
                Toggle::make('has_video')->label('Has video introduction')->live()->columnSpanFull(),
                TextInput::make('video_code')->label('YouTube code')->placeholder('dQw4w9WgXcQ')->helperText('The part after v= in the YouTube link. A play button is shown over the photo.')->visible(fn ($get) => (bool) $get('has_video'))->required(fn ($get) => (bool) $get('has_video'))->columnSpanFull(),
                CuratorPicker::make('photo_media_id')->label('Photo')->extraFieldWrapperAttributes(['class' => 'ath-fit ath-fit--portrait'])->helperText('Portrait, 4:5 (for example 800 x 1000 pixels).')->columnSpanFull(),
            ]),
            Section::make('Chips')->description('Small labels with an icon under the name, e.g. "Licensed Trekking Guide" or "English, Nepali, German". Icons come from Website > Icons.')->collapsible()->components([
                Repeater::make('chips')->label('')->addActionLabel('Add chip')->defaultItems(0)->reorderable()->compact()->table([
                    TableColumn::make('Text')->width('60%'),
                    TableColumn::make('Icon'),
                ])->components([
                    TextInput::make('text')->required(),
                    Select::make('icon')->options($icons)->allowHtml()->native(false)->searchable()->placeholder('No icon'),
                ]),
            ]),
            Section::make('Introduction')->components([
                RichEditor::make('intro')->label('Intro text')->helperText(self::BULLETS)->extraAttributes(['class' => 'ath-bullets-green']),
                RichEditor::make('more_info')->label('More info')->helperText('Shown after the intro. Long text is clipped at about 600 characters with a "Read more" button. '.self::BULLETS)->extraAttributes(['class' => 'ath-bullets-green']),
                Textarea::make('quote')->rows(2)->helperText('Optional. Shown as a quote beside the more info.'),
            ]),
            Section::make('Contact')->description('Choose the Ace expert from Site settings: their phone and WhatsApp are shown beside the more info, instead of the quote. Change the numbers in Site settings > Ace Experts.')->visible(fn ($get) => in_array('representatives', (array) $get('categories'), true))->columns(2)->components([
                Select::make('contact.expert')->label('Expert')->options(fn () => collect(Setting::where('key', 'ace_experts')->value('value') ?: [])->pluck('name', 'name')->filter()->all())->searchable()->native(false)->columnSpanFull(),
                TextInput::make('contact.title')->placeholder('Contact Kathy'),
                TextInput::make('contact.text')->label('Short text')->placeholder('Planning a trip from North America? Message or call Kathy directly.'),
            ]),
            Section::make('Photo galleries')->description('Each gallery has a heading and its photos.')->collapsed()->components([
                Repeater::make('galleries')->label('')->addActionLabel('Add gallery')->defaultItems(0)->reorderable()->collapsible()->itemLabel(fn ($state) => $state['title'] ?? 'Gallery')->components([
                    TextInput::make('title')->default('Photos')->helperText('The heading of this gallery.'),
                    CuratorPicker::make('photo_ids')->label('Photos (the first photo is the main one; drag to reorder)')->multiple()->columnSpanFull(),
                ]),
            ]),
            Section::make('Certificates')->collapsed()->components([
                Repeater::make('certificates')->label('')->addActionLabel('Add certificate')->defaultItems(0)->reorderable()->columns(3)->components([
                    CuratorPicker::make('media_id')->label('Certificate photo')->extraFieldWrapperAttributes(['class' => 'ath-fit ath-fit--thumb']),
                    TextInput::make('title')->required(),
                    TextInput::make('awarding_body')->label('Awarding body'),
                ]),
            ]),
            Section::make('Trips led')->description('Trips this person leads or looks after. They are shown as a row of trip cards on the profile, in the order you pick them.')->collapsed()->components([
                Select::make('led_trip_ids')->label('Trips')->multiple()->searchable()->preload()->options(fn () => \App\Models\Trip::orderBy('title')->pluck('title', 'id')->all()),
            ]),
            Section::make('Search engines and order')->collapsed()->columns(2)->components([
                TextInput::make('seo.title')->label('SEO title'),
                Textarea::make('seo.description')->label('SEO description')->rows(2),
                TextInput::make('sort')->numeric()->default(fn () => ((int) TeamMember::max('sort')) + 1)->helperText('The order on the Meet our team page (lowest first). Drag the rows in the list to change it.'),
                Toggle::make('is_active')->default(true),
            ]),
        ]);
    }
}
