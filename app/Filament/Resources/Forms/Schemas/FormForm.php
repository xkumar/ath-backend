<?php

namespace App\Filament\Resources\Forms\Schemas;

use App\Forms\FieldTypes;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class FormForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Form')->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(120)->live(onBlur: true)
                    ->afterStateUpdated(fn ($state, $set, $get) => $get('slug') ?: $set('slug', Str::slug($state))),
                TextInput::make('slug')->required()->unique(ignoreRecord: true)->alphaDash()
                    ->helperText('Used by the website to find this form. Change it only if the website is changed too.'),
                Textarea::make('description')->rows(2)->columnSpanFull()->helperText('For your team only: where this form is used.'),
                Toggle::make('is_active')->default(true)->label('Form is switched on'),
            ]),

            Section::make('Fields')->description('Drag to reorder. Change labels, add or remove fields. Changes show on the website straight away.')->schema([
                Repeater::make('fields')->hiddenLabel()->defaultItems(0)->collapsible()->collapsed()->cloneable()->reorderable()
                    ->addActionLabel('Add a field')->columns(2)
                    ->itemLabel(fn (array $state) => trim(($state['label'] ?? 'New field').' · '.(FieldTypes::TYPES[$state['type'] ?? ''] ?? '')).(! empty($state['required']) ? ' *' : ''))
                    ->schema([
                        Hidden::make('id')->default(fn () => Str::random(8)),
                        TextInput::make('label')->required()->maxLength(160)->live(onBlur: true)
                            ->afterStateUpdated(fn ($state, $set, $get) => $get('name') ?: $set('name', FieldTypes::slug((string) $state))),
                        Select::make('type')->options(FieldTypes::TYPES)->required()->default('text')->live(),
                        TextInput::make('name')->label('Field key')->required()->alphaDash()->maxLength(60)
                            ->helperText('Used in emails as {key}. Leave it unchanged once entries exist.'),
                        Select::make('width')->options(['full' => 'Full width', 'half' => 'Half width'])->default('full'),
                        Toggle::make('required')->visible(fn ($get) => $get('type') !== 'hidden'),
                        Toggle::make('future_only')->label('Only dates from today onward')->visible(fn ($get) => $get('type') === 'date'),
                        TextInput::make('placeholder')->visible(fn ($get) => in_array($get('type'), ['text', 'email', 'tel', 'number', 'textarea', 'select', 'country'], true)),
                        TextInput::make('help')->label('Help text')->visible(fn ($get) => $get('type') !== 'hidden')->columnSpanFull(),
                        Select::make('role')->label('Show in entries list as')->options(FieldTypes::ROLES)->placeholder('Not shown')
                            ->visible(fn ($get) => in_array($get('type'), ['text', 'email', 'tel', 'select', 'country'], true)),
                        Select::make('prefill')->label('Filled in with')->options(FieldTypes::PREFILLS)->visible(fn ($get) => $get('type') === 'hidden')->required(fn ($get) => $get('type') === 'hidden'),
                        Textarea::make('options')->label('Choices')->rows(6)->columnSpanFull()
                            ->visible(fn ($get) => FieldTypes::hasOptions((string) $get('type')))
                            ->helperText('One choice per line. To show different wording than the saved value, write value|label.')
                            ->formatStateUsing(fn ($state) => is_array($state)
                                ? collect($state)->map(fn ($o) => ($o['value'] ?? '') === ($o['label'] ?? '') ? $o['value'] : ($o['value'] ?? '').'|'.($o['label'] ?? ''))->implode("\n")
                                : $state)
                            ->dehydrateStateUsing(fn ($state) => is_string($state)
                                ? collect(preg_split('/\r?\n/', $state))->map(fn ($l) => trim($l))->filter()->map(function ($l) {
                                    [$v, $label] = array_pad(explode('|', $l, 2), 2, null);

                                    return ['value' => trim($v), 'label' => trim($label ?? $v)];
                                })->values()->all()
                                : $state),
                    ]),
            ]),

            Section::make('Button and messages')->columns(2)->schema([
                TextInput::make('settings.submit_label')->label('Submit button text')->default('Submit'),
                TextInput::make('settings.success_title')->label('Thank-you title')->default('Thank you'),
                Textarea::make('settings.success_message')->label('Thank-you message')->rows(2)->columnSpanFull()
                    ->default('Thanks for your inquiry. A member of our team will reply within 24 hours.'),
            ]),

            Section::make('Spam protection')->description('Every submission also passes a hidden trap field and a per-address rate limit (6 per 10 minutes).')->columns(2)->schema([
                Toggle::make('settings.turnstile')->label('"I am human" check (Cloudflare Turnstile)')->default(true),
                Toggle::make('settings.time_check')->label('Reject forms sent faster than a person can type')->default(true),
                TextInput::make('settings.min_seconds')->numeric()->default(4)->minValue(1)->suffix('seconds')->label('Shortest time a person needs'),
                TextInput::make('settings.max_links')->numeric()->default(2)->minValue(0)->label('Most links allowed in a text answer')->helperText('More than this goes to Spam.'),
                Textarea::make('settings.blocked_words')->rows(3)->columnSpanFull()->label('Blocked words')->helperText('One per line. An entry containing any of them goes to Spam.'),
            ]),
        ]);
    }
}
