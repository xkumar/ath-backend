<?php

namespace App\Support\PageTemplates;

use App\Models\Page;

/**
 * A page layout. Each template says which fields its page has in the admin (everything is saved in the page's own
 * `sections`) and which extra data it needs from the rest of the site. To add a layout: write a class here,
 * add it to PageTemplates::ALL, and add the matching React component in the frontend (components/pages/templates).
 */
abstract class PageTemplate
{
    abstract public static function label(): string;

    /** @return array<int, \Filament\Schemas\Components\Component> Fields saved as sections.* */
    abstract public static function fields(): array;

    /** What a field shows when it was left empty in the admin. */
    public static function defaults(): array
    {
        return [];
    }

    /** Extra data the layout needs besides the page's own fields (reviews, team members...). */
    public static function data(Page $page): array
    {
        return [];
    }
}
