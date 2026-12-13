<?php

namespace App\Filament\Resources\FormSubmissions\Pages;

use App\Filament\Resources\FormSubmissions\FormSubmissionResource;
use App\Models\FormSubmission;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListFormSubmissions extends ListRecords
{
    protected static string $resource = FormSubmissionResource::class;

    public function getTabs(): array
    {
        return [
            'inbox' => Tab::make('Inbox')->modifyQueryUsing(fn ($query) => $query->where('is_spam', false))
                ->badge(FormSubmission::where('is_spam', false)->count()),
            'unread' => Tab::make('Unread')->modifyQueryUsing(fn ($query) => $query->where('is_spam', false)->where('is_read', false))
                ->badge(FormSubmission::where('is_spam', false)->where('is_read', false)->count())->badgeColor('warning'),
            'spam' => Tab::make('Spam')->modifyQueryUsing(fn ($query) => $query->where('is_spam', true))
                ->badge(FormSubmission::where('is_spam', true)->count())->badgeColor('danger'),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'inbox';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('Export to CSV')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->action(fn (): StreamedResponse => $this->exportCsv()),
        ];
    }

    /**
     * A value as it is safe to open in Excel: what a visitor typed must never run as a formula. Such a value gets a leading
     * apostrophe; a phone number like "+977 98..." is left as it is.
     */
    public static function cell(mixed $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=@\t\r]|^[+-](?![\d\s().-]*$)/', $value) ? "'".$value : $value;
    }

    /** Everything on the current tab and filters, one column per question that appears in any entry. */
    private function exportCsv(): StreamedResponse
    {
        $rows = $this->getFilteredSortedTableQuery()->with(['form', 'trip'])->get();
        $questions = $rows->flatMap(fn ($r) => collect($r->fields)->where('type', '!=', 'hidden')->pluck('label'))->unique()->values();

        return response()->streamDownload(function () use ($rows, $questions) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");   // so Excel reads UTF-8 correctly
            fputcsv($out, array_map(self::cell(...), array_merge(['Received', 'Form', 'Trip', 'Status', 'IP'], $questions->all())));
            foreach ($rows as $r) {
                $answers = collect($r->fields)->mapWithKeys(fn ($f) => [$f['label'] => $f['display'] ?? '']);
                fputcsv($out, array_map(self::cell(...), array_merge(
                    [$r->created_at->format('Y-m-d H:i'), $r->form?->name, $r->trip?->title, $r->is_spam ? 'Spam' : ($r->is_read ? 'Read' : 'New'), $r->ip],
                    $questions->map(fn ($q) => $answers[$q] ?? '')->all(),
                )));
            }
            fclose($out);
        }, 'entries-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
