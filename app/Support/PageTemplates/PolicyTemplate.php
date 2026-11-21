<?php

namespace App\Support\PageTemplates;

use App\Models\Page;
use App\Support\PostBody;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;

/**
 * "Policy page" (designed in docs/mockups/sustainability-policy.html and terms.html): a long text with an "On this page" list that is
 * made from its headings. The whole text is one rich text field, so it can be pasted in one go. Used for the sustainability policy and
 * the other long documents (terms, privacy, cookies). Optional extras: a "last updated" line (rich text, so it can carry a link), and a highlighted notice above
 * the text.
 */
class PolicyTemplate extends PageTemplate
{
    public static function label(): string
    {
        return 'Policy page (long text with contents list)';
    }

    public static function fields(): array
    {
        $basic = [['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['clearFormatting'], ['undo', 'redo']];

        return [
            Section::make('Version line')->columnSpanFull()->collapsible()->schema([
                RichEditor::make('sections.updated')->hiddenLabel()->columnSpanFull()->toolbarButtons($basic)
                    ->helperText('A small line under the introduction, for example "Last updated 13 August 2026 · applies to bookings made on or after this date". It can hold a link (for example to the previous terms). Optional.'),
            ]),

            Section::make('Notice above the text')->columnSpanFull()->collapsible()->collapsed()->description('A highlighted box at the top of the text, for something time-sensitive. Leave both empty to show no notice.')->schema([
                TextInput::make('sections.notice_title')->label('Title')->maxLength(200),
                RichEditor::make('sections.notice')->label('Text')->toolbarButtons($basic),
            ]),

            Section::make('Content')->columnSpanFull()->schema([
                Placeholder::make('policy_note')->label('')->content('Paste the whole text into the box below. Every "Heading 2" becomes an entry in the "On this page" list on the left; use "Heading 3" for the sub-headings inside a section.'),
                RichEditor::make('sections.body')->hiddenLabel()->minHeight('32rem')
                    ->toolbarButtons([['h2', 'h3'], ['bold', 'italic', 'strike', 'link'], ['bulletList', 'orderedList'], ['blockquote', 'table'], ['clearFormatting'], ['undo', 'redo']])
                    ->helperText('Pasting from Word, Google Docs or another web page keeps headings, bold, lists, links and tables. A line that is only bold stays a bold line: select it and choose Heading 3 to make it a sub-heading.'),
            ]),


        ];
    }

    public static function data(Page $page): array
    {
        $s = $page->sections ?? [];
        $body = PostBody::prepare((string) ($s['body'] ?? ''));
        $clean = fn ($h) => trim((string) $h) === '' || trim(strip_tags((string) $h)) === '' ? null : PostBody::prepare((string) $h)['html'];


        return [
            'html' => $body['html'],
            'toc' => $body['toc'],
            'updated' => $clean($s['updated'] ?? null),
            'notice' => filled($s['notice'] ?? null) && trim(strip_tags((string) $s['notice'])) !== '' ? ['title' => ($s['notice_title'] ?? null) ?: null, 'html' => $clean($s['notice'])] : null,
        ];
    }
}
