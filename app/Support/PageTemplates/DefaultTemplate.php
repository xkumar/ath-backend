<?php

namespace App\Support\PageTemplates;

use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;

class DefaultTemplate extends PageTemplate
{
    public static function label(): string
    {
        return 'Standard text page';
    }

    public static function fields(): array
    {
        return [
            Textarea::make('sections.intro')->label('Intro')->rows(3)->columnSpanFull(),
            RichEditor::make('sections.body')->label('Page text')->columnSpanFull(),
        ];
    }
}
