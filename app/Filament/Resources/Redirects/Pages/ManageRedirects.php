<?php

namespace App\Filament\Resources\Redirects\Pages;

use App\Filament\Resources\Redirects\RedirectResource;
use App\Models\Redirect;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Storage;

class ManageRedirects extends ManageRecords
{
    protected static string $resource = RedirectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')->label('Import CSV')->icon('heroicon-o-arrow-up-tray')->color('gray')->modalHeading('Import redirects from a CSV file')
                ->modalDescription('One redirect per line: old address, new address, and optionally the type (301, 302 or 410) and a note. A first line with titles is fine. Addresses already in the list are updated.')
                ->modalSubmitActionLabel('Import')
                ->schema([FileUpload::make('file')->label('CSV file')->required()->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel'])->disk('local')->directory('imports')->visibility('private')])
                ->action(function (array $data) {
                    $res = self::importCsv(Storage::disk('local')->path($data['file']));
                    Storage::disk('local')->delete($data['file']);
                    Notification::make()->title($res['added'].' added, '.$res['updated'].' updated'.($res['skipped'] ? ', '.$res['skipped'].' skipped' : ''))
                        ->body($res['problems'] ? implode("\n", array_slice($res['problems'], 0, 6)) : null)->{$res['skipped'] ? 'warning' : 'success'}()->persistent((bool) $res['skipped'])->send();
                }),
            CreateAction::make(),
        ];
    }

    /** @return array{added:int,updated:int,skipped:int,problems:list<string>} */
    public static function importCsv(string $file): array
    {
        $out = ['added' => 0, 'updated' => 0, 'skipped' => 0, 'problems' => []];
        $h = fopen($file, 'r');
        $n = 0;
        while (($row = fgetcsv($h, 2000, ',', '"', '')) !== false) {
            $n++;
            $row = array_map(fn ($c) => trim((string) $c), $row);
            if (! array_filter($row) || ($n === 1 && preg_match('/^(from|old|source)/i', $row[0]))) {
                continue;   // an empty line or the line with titles
            }
            [$from, $to, $status, $note] = [$row[0] ?? '', $row[1] ?? '', (int) ($row[2] ?? 301) ?: 301, $row[3] ?? null];
            if ($from === '' || ! in_array($status, [301, 302, 410], true) || ($status !== 410 && $to === '')) {
                $out['skipped']++;
                $out['problems'][] = "Line $n: needs an old address, a new address and a type of 301, 302 or 410.";
                continue;
            }
            if ($status !== 410 && Redirect::wouldLoop($from, $to)) {
                $out['skipped']++;
                $out['problems'][] = "Line $n: $from would go round in a circle.";
                continue;
            }
            $r = Redirect::firstOrNew(['from_path' => Redirect::normalize($from, true)]);
            $r->exists ? $out['updated']++ : $out['added']++;
            $r->fill(['to_path' => $to, 'status_code' => $status, 'is_active' => true, 'note' => $note ?: $r->note])->save();
        }
        fclose($h);

        return $out;
    }
}
