<?php

namespace App\Support\Editor;

use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\EditorCommand;
use Filament\Forms\Components\RichEditor\Plugins\Contracts\RichContentPlugin;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

/**
 * The link window of the text editor gets a "No follow" box next to "Open in new tab". It writes rel="nofollow" on the link,
 * which tells search engines not to pass credit to that address. Used for every text editor (see AppServiceProvider).
 * It replaces the editor's own "link" button and window, which only know about the address and the new tab.
 */
class NofollowLinkPlugin implements RichContentPlugin
{
    public function getTipTapPhpExtensions(): array
    {
        return [];
    }

    public function getTipTapJsExtensions(): array
    {
        return [];
    }

    public function getEditorTools(): array
    {
        return [
            RichEditorTool::make('link')
                ->label(__('filament-forms::components.rich_editor.tools.link'))
                ->action(arguments: '{ url: $getEditor().getAttributes(\'link\')?.href, shouldOpenInNewTab: $getEditor().getAttributes(\'link\')?.target === \'_blank\', shouldNofollow: ($getEditor().getAttributes(\'link\')?.rel ?? \'\').split(\' \').includes(\'nofollow\') }')
                ->toggle()
                ->icon(Heroicon::Link),
        ];
    }

    public function getEditorActions(): array
    {
        return [
            Action::make('link')
                ->label(__('filament-forms::components.rich_editor.actions.link.label'))
                ->modalHeading(__('filament-forms::components.rich_editor.actions.link.modal.heading'))
                ->modalWidth(Width::Large)
                ->fillForm(fn (array $arguments): array => [
                    'url' => $arguments['url'] ?? null,
                    'shouldOpenInNewTab' => $arguments['shouldOpenInNewTab'] ?? false,
                    'shouldNofollow' => $arguments['shouldNofollow'] ?? false,
                ])
                ->schema([
                    TextInput::make('url')
                        ->label(__('filament-forms::components.rich_editor.actions.link.modal.form.url.label'))
                        ->inputMode('url'),
                    Grid::make(2)->schema([
                        Checkbox::make('shouldOpenInNewTab')
                            ->label(__('filament-forms::components.rich_editor.actions.link.modal.form.should_open_in_new_tab.label')),
                        Checkbox::make('shouldNofollow')
                            ->label('No follow'),
                    ]),
                ])
                ->action(function (array $arguments, array $data, RichEditor $component): void {
                    $isSingleCharacterSelection = ($arguments['editorSelection']['head'] ?? null) === ($arguments['editorSelection']['anchor'] ?? null);
                    $extend = $isSingleCharacterSelection ? [EditorCommand::make('extendMarkRange', arguments: ['link'])] : [];

                    if (blank($data['url'] ?? null)) {
                        $component->runCommands([...$extend, EditorCommand::make('unsetLink')], editorSelection: $arguments['editorSelection']);

                        return;
                    }

                    $component->runCommands(
                        [
                            ...$extend,
                            EditorCommand::make('setLink', arguments: [[
                                'href' => $data['url'],
                                'target' => ($data['shouldOpenInNewTab'] ?? false) ? '_blank' : null,
                                'rel' => ($data['shouldNofollow'] ?? false) ? 'nofollow' : null,
                            ]]),
                        ],
                        editorSelection: $arguments['editorSelection'],
                    );
                }),
        ];
    }
}
