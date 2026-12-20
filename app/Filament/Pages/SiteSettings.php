<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Awcodes\Curator\Components\Forms\CuratorPicker;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** Everything in the global header, footer, trust numbers and payment settings. Stored in the `settings` table. */
class SiteSettings extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|\UnitEnum|null $navigationGroup = 'Website';

    protected static ?int $navigationSort = 9;

    protected static ?string $title = 'Site settings';

    protected string $view = 'filament.pages.site-settings';

    public ?array $data = [];

    public function mount(): void
    {
        $state = Setting::pluck('value', 'key')->all();
        $state = $state + array_diff_key(\App\Support\SeoSettings::DEFAULTS, $state);   // a setting never saved shows its default
        $state = $state + \App\Support\AskAi::defaults();
        // experts saved before the header switch existed are shown in the header
        $state['ace_experts'] = array_map(fn ($e) => $e + ['show_in_header' => true], $state['ace_experts'] ?? []);
        $state['office_hours_week'] = \App\Support\OfficeHours::week($state['office_hours_week'] ?? null);
        $this->form->fill($state);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(1)->components([
            Tabs::make('settings')->persistTabInQueryString()->tabs([
                Tab::make('Company')->id('company')->icon(Heroicon::OutlinedBuildingOffice2)->schema([
                    Section::make('Logo')->description('The logo shown in the header and footer.')->schema([
                        CuratorPicker::make('site_logo')->hiddenLabel()->extraFieldWrapperAttributes(['class' => 'ath-pick ath-pick--logo']),
                    ]),
                    Section::make('Head office')->columns(2)->schema([
                        Textarea::make('address')->rows(2)->columnSpanFull(),
                        Repeater::make('landlines')->label('Landline numbers')->defaultItems(0)->addActionLabel('Add a landline')->reorderable()
                            ->simple(TextInput::make('number')->required()->tel()->placeholder('+977 1 4701888')),
                        TextInput::make('email')->email(),
                        Repeater::make('office_hours_week')->label('Office hours')->columnSpanFull()->addable(false)->deletable(false)->reorderable(false)->defaultItems(7)
                            ->helperText('Nepal time. The footer, the Contact us page and the "open now" label are made from this.')
                            ->table([TableColumn::make('Day'), TableColumn::make('Open'), TableColumn::make('From'), TableColumn::make('To')])
                            ->schema([
                                TextInput::make('day')->readOnly()->dehydrated(),
                                Toggle::make('open')->live(),
                                TimePicker::make('from')->seconds(false)->native(false)->disabled(fn (Get $get) => ! $get('open'))->dehydrated(),
                                TimePicker::make('to')->seconds(false)->native(false)->disabled(fn (Get $get) => ! $get('open'))->dehydrated(),
                            ]),
                        TextInput::make('office_hours')->label('Note under the hours (optional)')->placeholder('Closed on public holidays')->columnSpanFull(),
                    ]),
                    Section::make('Legal')->description('Shown in the copyright line at the bottom of every page. A number left empty is left out.')->columns(2)->schema([
                        TextInput::make('tourism_license_no')->label('Tourism License Number')->maxLength(60),
                        TextInput::make('company_reg_no')->label('Registration Number')->maxLength(60),
                    ]),
                    Section::make('Social')->columns(2)->schema([
                        TextInput::make('facebook')->url(),
                        TextInput::make('facebook_group')->label('Facebook group')->url(),
                        TextInput::make('instagram')->url(),
                        TextInput::make('youtube')->url(),
                        TextInput::make('tiktok')->url(),
                        TextInput::make('x_twitter')->label('X')->url(),
                    ]),
                ]),
                Tab::make('Contacts')->id('contacts')->icon(Heroicon::OutlinedPhone)->schema([
                    Section::make('Ace Experts')->description('The people customers can call or WhatsApp (help cards, contact blocks). Drag to reorder.')->schema([
                        Repeater::make('ace_experts')->hiddenLabel()->defaultItems(0)->reorderable()->collapsible()->collapsed()->addActionLabel('Add an expert')
                            ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                            ->schema([
                                Grid::make(['default' => 1, 'md' => 3])->schema([
                                    TextInput::make('name')->required()->maxLength(80),
                                    Select::make('phone_country')->label('Country')->options(self::phoneCountries())->searchable()->default('NP'),
                                    TextInput::make('phone')->label('Phone number')->tel()->placeholder('985 1233710')->helperText('Without the country code.'),
                                ]),
                                Grid::make(['default' => 1, 'md' => 3])->schema([
                                    CuratorPicker::make('photo')->label('Photo')->extraFieldWrapperAttributes(['class' => 'ath-pick ath-pick--expert']),
                                    Toggle::make('whatsapp')->label('Available on WhatsApp')->default(true)->inline(false),
                                    Toggle::make('show_in_header')->label('Show contact on header')->default(true)->inline(false),
                                ]),
                            ]),
                    ]),
                    Section::make('Emergency SOS (24x7)')->columns(2)->schema([
                        TextInput::make('sos_whatsapp')->label('WhatsApp')->tel()->placeholder('+977 985 1233710'),
                        TextInput::make('sos_mobile')->label('Mobile')->tel()->placeholder('+977 985 1233710'),
                    ]),
                    Section::make('Schedule a call')->columns(2)->schema([
                        TextInput::make('calendly_link')->label('Calendly link')->url()->maxLength(500)->placeholder('https://calendly.com/your-name/meeting')->helperText('The "Schedule a Call" button in "Speak to an Expert" on the home page opens this link in a new tab.')->columnSpanFull(),
                    ]),
                    Section::make('Numbers in the form emails')->description('Shown in the black footer of the emails the contact, inquiry and private trip forms send (to your team and to travellers), under the head office and SOS numbers above.')->schema([
                        Repeater::make('email_team')->hiddenLabel()->defaultItems(0)->reorderable()->addActionLabel('Add a number')->table([TableColumn::make('Name'), TableColumn::make('Phone')])
                            ->schema([TextInput::make('name')->required()->maxLength(80)->placeholder('Sujan (Mr.)'), TextInput::make('phone')->required()->tel()->placeholder('+977 9851233710')]),
                    ]),
                ]),
                Tab::make('Reviews & awards')->id('reviews')->icon(Heroicon::OutlinedStar)->schema([
                    Section::make('Review counts')->description('Entered by hand. The Tripadvisor and Google counts also show under each trip title. Type {total-reviews} in any text of the home, trip, About us, blog or other pages to show the total of the four counts, rounded down to a hundred (4,827 shows as 4,800).')->schema([
                        ...collect(['tripadvisor' => 'Tripadvisor', 'google' => 'Google', 'trustpilot' => 'Trustpilot', 'exped' => 'Exped'])->map(
                            fn ($label, $key) => Grid::make(['default' => 1, 'md' => 2])->schema([
                                TextInput::make("{$key}_review_count")->label("{$label} review count")->numeric()->minValue(0),
                                TextInput::make("{$key}_url")->label("{$label} URL")->url(),
                            ]),
                        )->values()->all(),
                    ]),
                    Section::make('Tripadvisor award')->description('The Travelers\' Choice badge shown next to the representatives in the footer.')->columns(2)->schema([
                        CuratorPicker::make('tripadvisor_award_logo')->label('Award logo')->extraFieldWrapperAttributes(['class' => 'ath-pick ath-pick--award']),
                        Toggle::make('tripadvisor_award_show')->label('Show on the website')->default(true),
                    ]),
                    Section::make('Recommended by')->description('Logos of the organisations that recommend Ace. The name is for your reference and is used as the logo\'s alt text.')->schema([
                        Repeater::make('recommended')->hiddenLabel()->defaultItems(0)->reorderable()->collapsible()->collapsed()->addActionLabel('Add a logo')
                            ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                            ->schema([
                                Grid::make(['default' => 1, 'md' => 2])->schema([
                                    TextInput::make('name')->required()->maxLength(80),
                                    CuratorPicker::make('logo')->label('Logo')->extraFieldWrapperAttributes(['class' => 'ath-pick ath-pick--rec']),
                                    TextInput::make('url')->label('Link (optional)')->url()->placeholder('https://...')->columnSpanFull(),
                                ]),
                            ]),
                    ]),
                ]),
                Tab::make('Footer')->id('footer')->icon(Heroicon::OutlinedRectangleGroup)->schema([
                    Section::make('Footer: newsletter')->description('The sign-up band at the top of the footer, on every page. Sign-ups are saved in Forms > Entries ("Newsletter sign-up"), and no emails are sent. The fields and thank-you message are edited under Forms > Newsletter sign-up.')->columns(2)->schema([
                        TextInput::make('footer_newsletter_heading')->label('Heading')->placeholder('Sign up for our newsletter')->columnSpanFull(),
                        Textarea::make('footer_newsletter_text')->label('Text under the heading')->rows(2)->columnSpanFull(),
                        Textarea::make('footer_newsletter_note')->label('Small print under the form')->rows(2)->columnSpanFull()->placeholder('By subscribing you agree to receive emails from Ace the Himalaya. Unsubscribe at any time.'),
                    ]),
                    Section::make('Footer: We\'re associated with')->description('The scrolling row of logos above the footer links, on every page. Drag to reorder.')->schema([
                        TextInput::make('footer_associated_heading')->label('Heading')->placeholder("We're associated with"),
                        Repeater::make('footer_associated')->hiddenLabel()->defaultItems(0)->reorderable()->collapsible()->collapsed()->addActionLabel('Add a logo')
                            ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                            ->schema([
                                CuratorPicker::make('image')->label('Logo')->extraFieldWrapperAttributes(['class' => 'ath-pick ath-pick--rec']),
                                TextInput::make('title')->required()->maxLength(120)->helperText('Used as the description of the logo.'),
                            ]),
                    ]),
                    Section::make('Footer: Ask AI about us')->description('Chatbot logos under the footer logo. Each opens in a new tab and asks about Ace the Himalaya.')->columns(3)->schema([
                        Toggle::make('ask_ai_show')->label('Show this section on the website')->live()->columnSpanFull(),
                        Textarea::make('ask_ai_prompt')->label('Question sent to the chatbot')->rows(2)->maxLength(500)->columnSpanFull()
                            ->placeholder(\App\Support\AskAi::PROMPT)->helperText('Leave empty to use the question shown in grey.')
                            ->visible(fn (Get $get) => (bool) $get('ask_ai_show'))->dehydratedWhenHidden(),
                        ...collect(\App\Support\AskAi::BOTS)->map(fn ($label, $key) => Toggle::make("ask_ai_{$key}")->label($label)->visible(fn (Get $get) => (bool) $get('ask_ai_show'))->dehydratedWhenHidden())->values()->all(),
                    ]),
                    Section::make('CO2 neutral website')->columns(2)->schema([
                        CuratorPicker::make('co2_logo')->label('Logo')->extraFieldWrapperAttributes(['class' => 'ath-pick ath-pick--co2']),
                        Group::make([
                            Toggle::make('co2_show')->label('Show on the website')->default(false),
                            TextInput::make('co2_url')->label('Certificate link (optional)')->url(),
                        ]),
                    ]),
                ]),
                Tab::make('Trip pages')->id('trip-pages')->icon(Heroicon::OutlinedMap)->schema([
                    Section::make('What makes this trip different')->description('A block on every trip page, just before "Good to know": an icon, a title and some text for each point (community work, sustainability...). Drag to reorder.')->schema([
                        TextInput::make('different_title')->label('Section heading')->placeholder('What makes this trip different?'),
                        Repeater::make('different_items')->hiddenLabel()->defaultItems(0)->reorderable()->collapsible()->addActionLabel('Add a point')
                            ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                            ->schema([
                                CuratorPicker::make('icon')->label('Icon')->extraFieldWrapperAttributes(['class' => 'ath-pick ath-pick--rec']),
                                TextInput::make('title')->required()->maxLength(120),
                                RichEditor::make('text')->required()->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])->minHeight('8rem'),
                            ]),
                    ]),
                    Section::make('Trip booking help video')->description('The "Need help booking your trip?" card on trip pages. It only shows on trips that have group departures, with the link for the trip\'s booking provider (YouTube).')->columns(2)->schema([
                        TextInput::make('help_video_title')->label('Title')->placeholder('Need help booking your trip?')->maxLength(120)->columnSpanFull(),
                        Textarea::make('help_video_description')->label('Description')->rows(2)->maxLength(200)->placeholder('Watch our step-by-step video guide.')->columnSpanFull(),
                        TextInput::make('help_video_wetravel')->label('Video link for WeTravel trips')->url()->placeholder('https://www.youtube.com/watch?v=...'),
                        TextInput::make('help_video_hbl')->label('Video link for HBL trips')->url()->placeholder('https://www.youtube.com/watch?v=...'),
                    ]),
                    Section::make('Notes')->description('Reusable notes: write each one once here, then tick it on the trips that need it (trip editor, Notes tab). They show under the itinerary, and a change here updates every trip that uses the note. Drag to reorder.')->schema([
                        Repeater::make('site_notes')->hiddenLabel()->defaultItems(0)->reorderable()->collapsible()->addActionLabel('Add a note')
                            ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                            ->schema([
                                \Filament\Forms\Components\Hidden::make('id')->default(fn () => \Illuminate\Support\Str::random(8)),
                                // shown as the whole marker so it can be copied; only the name inside it is saved ("code"), and nothing when it is the automatic one
                                TextInput::make('code')->label('Marker to paste inside other texts')->copyable()->maxLength(80)
                                    ->formatStateUsing(fn ($state, $get) => filled($get('id')) ? \App\Support\ItineraryNotes::marker($state ?: $get('id')) : $state)
                                    ->placeholder('{{note:helicopter-option}} (leave empty for an automatic one)')
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(fn ($state, $get, $set) => $set('code', \App\Support\ItineraryNotes::marker(\App\Support\ItineraryNotes::name($state) ?: (string) $get('id'))))
                                    ->dehydrateStateUsing(fn ($state, $get) => in_array($name = \App\Support\ItineraryNotes::name($state), ['', $get('id')], true) ? null : $name)
                                    ->regex('/^(\{\{note:)?[A-Za-z0-9_-]+(\}\})?$/')->distinct()
                                    ->validationMessages(['regex' => 'Use letters, numbers, - or _ only (no spaces).', 'distinct' => 'Another note already uses this marker.'])
                                    ->helperText('Paste this into any text field (itinerary day, overview, FAQ answer...) and the note appears there. You can change the name after "note:". If you do, update the places where the old marker is pasted (the first, automatic one keeps working).'),
                                Grid::make(['default' => 1, 'md' => 3])->schema([
                                    TextInput::make('title')->required()->maxLength(120)->placeholder('Helicopter Option'),
                                    Select::make('style')->options(\App\Support\ItineraryNotes::STYLES)->default('info')->required(),
                                    Select::make('icon')->options(\App\Support\ItineraryNotes::ICONS)->default('info')->required(),
                                ]),
                                RichEditor::make('text')->required()->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])->minHeight('8rem'),
                                Toggle::make('full')->label('Always show the whole note')->default(false)
                                    ->helperText('Off: long notes are cut after a few lines with a "Read more" button. On: the full text is always visible.'),
                            ]),
                    ]),
                ]),
                Tab::make('Trip lists')->id('trip-lists')->icon(Heroicon::OutlinedListBullet)->schema([
                    Section::make('Trip difficulty names')->description('The names you can choose from in the trip editor ("Difficulty name"). Drag to reorder.')->schema([
                        Repeater::make('difficulty_names')->hiddenLabel()->defaultItems(0)->reorderable()->addActionLabel('Add a name')
                            ->simple(TextInput::make('name')->required()->maxLength(60)->placeholder('Strenuous')),
                    ]),
                    Section::make('Itinerary activity types')->description('The kinds of activity you can add to a day (Flight, Drive, Trek...), each with its own icon on the trip page. Drag to reorder.')->schema([
                        Repeater::make('day_activity_types')->hiddenLabel()->defaultItems(0)->reorderable()->addActionLabel('Add an activity type')
                            ->table([
                                TableColumn::make('Name'),
                                TableColumn::make('Icon')->width('260px'),
                                TableColumn::make('Add "duration"')->width('140px'),
                            ])->schema([
                                \Filament\Schemas\Components\Group::make([
                                    TextInput::make('name')->required()->maxLength(40)->placeholder('Heli flight')->hiddenLabel(),
                                    \Filament\Forms\Components\Hidden::make('key'),
                                ]),
                                Select::make('icon')->options(\App\Support\ActivityIcons::options())->allowHtml()->required()->default('walk'),
                                Toggle::make('suffix')->inline(false)->hiddenLabel(),
                            ]),
                        \Filament\Forms\Components\Placeholder::make('suffix_help')->hiddenLabel()->content('"Add duration" shows the name as "Trek duration" instead of "Trek". Renaming a type updates every trip that uses it.'),
                    ]),
                    Section::make('Packing categories')->description('The categories you pick from in the packing list of a trip (General, Feet...), each with its icon. Drag to reorder. The icons are managed in Website > Icons (set: Trip page: equipment and packing list).')->schema([
                        Repeater::make('packing_categories')->hiddenLabel()->defaultItems(0)->reorderable()->addActionLabel('Add a category')
                            ->table([
                                TableColumn::make('Name'),
                                TableColumn::make('Icon')->width('280px'),
                            ])->schema([
                                TextInput::make('name')->required()->maxLength(80)->placeholder('Upper Body')->hiddenLabel(),
                                Select::make('icon')->options(fn () => \App\Support\IconRegistry::selectOptions())->allowHtml()->searchable()->native(false)->placeholder('Match from the name')->hiddenLabel(),
                            ]),
                    ]),
                ]),
                Tab::make('Booking & payments')->id('booking')->icon(Heroicon::OutlinedCreditCard)->schema([
                    Section::make('Booking and payments')->columns(2)->schema([
                        TextInput::make('processing_fee_percent')->numeric()->suffix('%')->helperText('Added on top of every HBL payment.'),
                        Select::make('default_booking_provider')->options(\App\Support\Options::PROVIDER)->label('Default provider for new trips'),
                        TextInput::make('staff_notification_email')->email()->label('Staff notification email'),
                    ]),
                    Section::make('Booking trust signals')->description('Short points shown under the Inquire button of the price card. Write them once here, then choose and order them per trip (Booking & prices tab). Use {deposit} for the trip\'s deposit percentage.')->schema([
                        Repeater::make('booking_trust_signals')->hiddenLabel()->defaultItems(0)->reorderable()->addActionLabel('Add a trust signal')
                            ->table([TableColumn::make('Text')])
                            ->schema([
                                \Filament\Forms\Components\Hidden::make('id')->default(fn () => \Illuminate\Support\Str::random(8)),
                                TextInput::make('text')->hiddenLabel()->required()->maxLength(120)->placeholder('Free cancellation up to 20 days before departure'),
                            ]),
                    ]),
                ]),
                // admins only: whatever the tag loads runs on every page of the website, the payment page included
                Tab::make('Tracking')->id('tracking')->icon(Heroicon::OutlinedChartBar)->visible(fn () => auth()->user()?->role === 'admin')->schema([
                    Section::make('Google Tag Manager')->description('Add Google Analytics, Google Ads and other tags inside Tag Manager. Only give people you trust access to that Tag Manager account: what they add there runs on this website.')->schema([
                        TextInput::make('gtm_id')->label('Google Tag Manager ID')->placeholder('GTM-ABC1234')->maxLength(20)
                            ->regex('/^GTM-[A-Z0-9]{4,12}$/i')->validationMessages(['regex' => 'This is not a Tag Manager ID. It starts with GTM- followed by letters and numbers.'])
                            ->dehydrateStateUsing(fn (?string $state) => filled($state) ? strtoupper(trim($state)) : null)
                            ->helperText('Only the ID, not the whole code. Leave empty to turn tracking off. Do not fill it in on a test copy of the website, or test visits end up in your reports.'),
                    ]),
                ]),
                Tab::make('SEO')->id('seo')->icon(Heroicon::OutlinedMagnifyingGlass)->schema([
                    Section::make('Homepage: search engines')->description('How the home page appears in Google and when it is shared. Left empty, the standard title and description are used.')->columns(1)->schema([
                        \App\Filament\Support\Seo::title('home_seo_title')->placeholder('Ace the Himalaya | Trekking in Nepal, Bhutan and Tibet')->helperText('About 50 to 60 characters is best.'),
                        \App\Filament\Support\Seo::description('home_seo_description', 3)->placeholder('Premier trekking company in Nepal. Local Himalayan experts since 2006...')->helperText('About 140 to 160 characters is best.'),
                        CuratorPicker::make('home_seo_image')->label('Share picture')->helperText('The picture shown when the home page is shared (Facebook, WhatsApp...). 1200 x 630 pixels works best.'),
                        Toggle::make('home_seo_noindex')->label('Hide the home page from search engines')->helperText('Leave off for the live site.'),
                    ]),
                    Section::make('Search engines')->description('What search engines are told about the business, and which structured-data blocks (schema) are switched on. The phone, e-mail, address, opening hours, social links and logo are taken from the settings above, so they are not asked again.')->columns(2)->collapsible()->collapsed()->schema([
                        TextInput::make('seo_legal_name')->label('Business name')->maxLength(120),
                        TextInput::make('seo_registered_name')->label('Legal Name')->maxLength(120)->placeholder('Ace the Himalaya Pvt. Ltd.'),
                        TextInput::make('seo_founding_year')->label('Founded in')->numeric()->minValue(1800)->maxValue((int) date('Y')),
                        TextInput::make('seo_founder')->label('Founder')->maxLength(120)->placeholder('Prem K. Khatry'),
                        Textarea::make('seo_description')->label('Short description of the business')->rows(3)->columnSpanFull(),
                        TextInput::make('seo_price_range')->label('Price range')->maxLength(10)->placeholder('$$')->helperText('$ cheap, $$ medium, $$$ expensive, $$$$ luxury.'),
                        TextInput::make('seo_country_code')->label('Country code')->maxLength(2)->placeholder('NP')->helperText('Two letters, for example NP.'),
                        TextInput::make('seo_address_locality')->label('City'), TextInput::make('seo_address_region')->label('Province or region'),
                        TextInput::make('seo_postal_code')->label('Postal code'),
                        TextInput::make('seo_map_link')->label('Map Link')->url()->maxLength(500)->placeholder('https://maps.app.goo.gl/...'),
                        Group::make([
                            TextInput::make('seo_latitude')->label('Latitude')->numeric()->placeholder('27.7152'),
                            TextInput::make('seo_longitude')->label('Longitude')->numeric()->placeholder('85.3123'),
                        ])->columns(2)->columnSpanFull(),
                        Repeater::make('seo_area_served')->label('Countries you run trips in')->defaultItems(0)->addActionLabel('Add a country')->reorderable()->simple(TextInput::make('value')->required()),
                        Repeater::make('seo_awards')->label('Awards')->defaultItems(0)->addActionLabel('Add an award')->reorderable()->simple(TextInput::make('value')->required()->placeholder('Tripadvisor Travellers\' Choice Best of the Best 2026'))
                            ->helperText('Shown to search engines as awards of the agency. Review scores are never put in the agency schema.'),
                        Section::make('Switch schema blocks on or off')->columns(3)->columnSpanFull()->schema([
                            Toggle::make('seo_agency_on')->label('Travel agency (every page)'), Toggle::make('seo_website_on')->label('Website (every page)'), Toggle::make('seo_breadcrumbs_on')->label('Breadcrumbs'),
                            Toggle::make('seo_trip_on')->label('Trip pages (trip, product, web page)'), Toggle::make('seo_blog_on')->label('Blog posts (article)'), Toggle::make('seo_faq_on')->label('FAQs (trips and blog posts)'),
                        ]),
                    ]),
                ]),
            ]),
        ]);
    }

    public function save(): void
    {
        $countsBefore = \App\Support\ReviewTotal::text();
        foreach ($this->form->getState() as $key => $value) {
            if ($key === 'suffix_help') {
                continue;
            }
            if ($key === 'day_activity_types') {
                $value = $this->withKeys($value);
            }
            // lists from repeaters are saved as plain lists, not keyed by their editor ids
            Setting::updateOrCreate(['key' => $key], ['value' => is_array($value) ? array_values($value) : $value]);
        }
        \App\Support\FrontendCache::home();
        \App\Support\FrontendCache::site();
        \App\Support\FrontendCache::allTrips();   // review counts and other settings appear on every trip page
        if (\App\Support\ReviewTotal::text() !== $countsBefore) {
            \App\Support\FrontendCache::content();   // {total-reviews} can be in any text of any page, so every page is refreshed
        }
        Notification::make()->title('Settings saved')->success()->send();
    }

    /** Each activity type keeps a stable key (made from its first name) so renaming it never breaks the trips that use it. */
    private function withKeys(array $items): array
    {
        $existing = collect(\App\Support\ActivityTypes::all())->pluck('key', 'name');   // name => key, to keep keys of types that were already saved
        $used = [];
        $out = [];
        foreach (array_values($items) as $item) {
            $key = $item['key'] ?? $existing[$item['name']] ?? \Illuminate\Support\Str::slug($item['name'], '_');
            while (in_array($key, $used, true)) {
                $key .= '_2';
            }
            $used[] = $key;
            $out[] = ['key' => $key, 'name' => $item['name'], 'icon' => $item['icon'], 'suffix' => (bool) ($item['suffix'] ?? false)];
        }

        return $out;
    }

    /** ISO code => "flag Country (+dial)" for the phone country select */
    public static function phoneCountries(): array
    {
        $flag = fn (string $iso) => mb_chr(0x1F1E6 + ord($iso[0]) - 65).mb_chr(0x1F1E6 + ord($iso[1]) - 65);

        return collect(json_decode(file_get_contents(database_path('data/countries.json')), true))
            ->mapWithKeys(fn ($c) => [$c[0] => $flag($c[0]).' '.$c[1].' ('.$c[2].')'])->all();
    }
}
