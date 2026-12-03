<?php

namespace App\Filament\Curator;

use Awcodes\Curator\Components\Forms\Uploader;
use Awcodes\Curator\Resources\Media\Schemas\MediaForm as BaseMediaForm;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Str;

/**
 * Media editor: alt text, title and caption are the same by default (like one description for the picture).
 * Turn the switch off to give each its own wording.
 */
class MediaForm extends BaseMediaForm
{
    /**
     * The form holds two upload boxes (the new file, and "replace" on the edit page), one of them always hidden. Both would note the
     * chosen file's name in the same place, and a hidden box wipes what it notes there: an upload then failed for want of the name.
     */
    public static function getUploaderField(): Uploader
    {
        return parent::getUploaderField()->storeFileNamesIn(fn (Uploader $component): string => static::isShown($component) ? 'originalFilename' : 'unusedFilename');
    }

    /** Whether the box and everything around it (its section or tab) is on the screen. */
    private static function isShown(Component $component): bool
    {
        for ($c = $component; $c; $c = $c->getContainer()->getParentComponent()) {
            if ($c->isHidden()) {
                return false;
            }
        }

        return true;
    }

    public static function getAdditionalInformationFormSchema(): array
    {
        return [
            TextInput::make('name')->label('File name')->hiddenOn('create')->required()
                ->dehydrateStateUsing(fn ($component, $state) => tap(Str::slug($state), fn ($v) => $component->state($v))),
            ...static::textFields(),
        ];
    }

    /** Title, alt text, caption and description with the "same text" switch (used on the edit page and in the pop-up). */
    public static function textFields(): array
    {
        $mirror = function (Get $get, Set $set, $state): void {
            if ($get('same_text')) {
                foreach (['alt', 'caption', 'description'] as $field) {
                    $set($field, $state);
                }
            }
        };

        return [
            Toggle::make('same_text')->label('Use the same text for title, alt text, caption and description')->default(true)->live()->dehydrated(false)
                ->afterStateHydrated(function (Toggle $component, $record) {
                    $component->state(! $record || ($record->alt === $record->title && $record->title === $record->caption && $record->title === $record->description));
                })
                ->afterStateUpdated(function (Get $get, Set $set, $state) {
                    if ($state) {
                        foreach (['alt', 'caption', 'description'] as $field) {
                            $set($field, $get('title'));
                        }
                    }
                }),
            TextInput::make('title')->label('Title')->live(debounce: 400)->afterStateUpdated($mirror)
                ->helperText('The other three fields follow the title while the switch above is on.'),
            TextInput::make('alt')->label('Alt text')->disabled(fn (Get $get) => (bool) $get('same_text'))->dehydrated()
                ->helperText('Read by screen readers and search engines. Describe what is in the picture.'),
            Textarea::make('caption')->label('Caption')->rows(2)->disabled(fn (Get $get) => (bool) $get('same_text'))->dehydrated(),
            Textarea::make('description')->label('Description')->rows(2)->disabled(fn (Get $get) => (bool) $get('same_text'))->dehydrated(),
        ];
    }
}
