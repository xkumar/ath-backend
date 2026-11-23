<?php

namespace App\Filament\Actions;

use App\Filament\Resources\TeamMembers\TeamMemberResource;
use App\Models\TeamMember;
use App\Support\TeamImport\TeamUrlImport;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use RuntimeException;

/** The "Import from current site" button of the Team members list: reads a member's page of the old site and saves them hidden. */
class ImportTeamMemberFromSite
{
    public static function make(): Action
    {
        return Action::make('import-from-site')
            ->label('Import from current site')
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->modalHeading('Import a team member from the current site')
            ->modalDescription('Paste the address of a team member on acethehimalaya.com. Their name, designation, biography, photo, photo gallery and certificates are read into a new member who is hidden (not shown on the website) until you switch them on. Pictures already in the media library are reused, not downloaded again.')
            ->modalSubmitActionLabel('Import member')
            ->schema([
                TextInput::make('url')->label('Team member address')->placeholder('https://www.acethehimalaya.com/team/prem-k-khatry/')->url()->required()->maxLength(500),
                Select::make('categories')->label('Categories')->multiple()->options(TeamMember::CATEGORIES)->helperText('The old pages do not say which group a person is in: choose it here.'),
            ])
            ->action(function (array $data, Action $action, $livewire) {
                try {
                    $member = (new TeamUrlImport)->run($data['url'], array_values((array) ($data['categories'] ?? [])));
                } catch (RuntimeException $e) {
                    Notification::make()->title('The team member was not imported')->body($e->getMessage())->danger()->send();
                    $action->halt();

                    return;
                }
                Notification::make()->title('Team member imported (hidden)')->body('Review them below: the "Import review" button lists what was found and what to check.')->success()->send();
                $livewire->redirect(TeamMemberResource::getUrl('edit', ['record' => $member]));
            });
    }

    public static function review(): Action
    {
        return Action::make('import-review')
            ->label('Import review')
            ->icon('heroicon-o-clipboard-document-check')
            ->color('warning')
            ->visible(fn ($record) => filled($record?->import_report))
            ->modalHeading('Review of the import')
            ->modalContent(fn ($record) => view('filament.team-import-report', ['report' => (array) $record->import_report, 'member' => $record]))
            ->modalSubmitActionLabel('Mark as reviewed')
            ->modalCancelActionLabel('Close')
            ->action(function ($record, $livewire) {
                $record->forceFill(['import_report' => null])->saveQuietly();
                Notification::make()->title('Marked as reviewed')->success()->send();
                $livewire->redirect(TeamMemberResource::getUrl('edit', ['record' => $record]));
            });
    }
}
