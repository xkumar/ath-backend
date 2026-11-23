<?php

namespace App\Filament\Actions;

use App\Filament\Resources\Posts\PostResource;
use App\Models\Author;
use App\Support\PostImport\PostUrlImport;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use RuntimeException;

/** The "Import from current site" button of the Posts list: reads a blog post of the old site and saves it as a draft. */
class ImportPostFromSite
{
    public static function make(): Action
    {
        return Action::make('import-from-site')
            ->label('Import from current site')
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->modalHeading('Import a blog post from the current site')
            ->modalDescription('Paste the address of a blog post on acethehimalaya.com. Its text, pictures, category and dates are read into a new post, saved as a draft (not published) so you can review it. Pictures already in the media library are reused, not downloaded again.')
            ->modalSubmitActionLabel('Import post')
            ->fillForm(fn () => ['author_id' => PostUrlImport::defaultAuthor()?->id])
            ->schema([
                TextInput::make('url')->label('Post address')->placeholder('https://www.acethehimalaya.com/best-time-to-visit-nepal/')->url()->required()->maxLength(500),
                Select::make('author_id')->label('Author')->options(fn () => Author::where('is_active', true)->orderBy('sort')->orderBy('name')->pluck('name', 'id'))->searchable()->placeholder('No author')
                    ->helperText('Imported posts get '.PostUrlImport::DEFAULT_AUTHOR.' unless you choose someone else.'),
            ])
            ->action(function (array $data, Action $action, $livewire) {
                try {
                    $post = (new PostUrlImport)->run($data['url'], $data['author_id'] ?? null);
                } catch (RuntimeException $e) {
                    Notification::make()->title('The post was not imported')->body($e->getMessage())->danger()->send();
                    $action->halt();

                    return;
                }
                Notification::make()->title('Post imported as a draft')->body('Review it below: the "Import review" button lists what was found and what to check.')->success()->send();
                $livewire->redirect(PostResource::getUrl('edit', ['record' => $post]));
            });
    }

    /** The "Import review" button of a post's edit page: what the import found, and "Mark as reviewed". */
    public static function review(): Action
    {
        return Action::make('import-review')
            ->label('Import review')
            ->icon('heroicon-o-clipboard-document-check')
            ->color('warning')
            ->visible(fn ($record) => filled($record?->import_report))
            ->modalHeading('Review of the import')
            ->modalContent(fn ($record) => view('filament.post-import-report', ['report' => (array) $record->import_report, 'post' => $record]))
            ->modalSubmitActionLabel('Mark as reviewed')
            ->modalCancelActionLabel('Close')
            ->action(function ($record, $livewire) {
                $record->forceFill(['import_report' => null])->saveQuietly();
                Notification::make()->title('Marked as reviewed')->success()->send();
                $livewire->redirect(PostResource::getUrl('edit', ['record' => $record]));
            });
    }
}
