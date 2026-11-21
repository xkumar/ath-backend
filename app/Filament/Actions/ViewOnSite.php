<?php

namespace App\Filament\Actions;

use Filament\Actions\Action;
use Illuminate\Database\Eloquent\Model;

/**
 * The "View" button of the admin: opens the record's page on the public website in a new tab.
 * It works for every model that has a getMenuUrl() (trips, pages, posts, activities, destinations, regions, team members).
 */
class ViewOnSite
{
    public static function make(): Action
    {
        return Action::make('view-on-site')->label('View')->icon('heroicon-o-eye')->color('gray')
            ->url(fn (Model $record) => rtrim(config('app.frontend_url'), '/').$record->getMenuUrl(), shouldOpenInNewTab: true)
            ->tooltip(fn (Model $record) => (isset($record->status) && $record->status !== 'published') ? 'Opens the site page. It is not published yet, so the site may show "not found".' : 'Open this page on the website');
    }
}
