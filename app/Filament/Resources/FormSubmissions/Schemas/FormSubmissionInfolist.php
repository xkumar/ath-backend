<?php

namespace App\Filament\Resources\FormSubmissions\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class FormSubmissionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Entry')->columns(4)->schema([
                TextEntry::make('form.name')->label('Form'),
                TextEntry::make('created_at')->label('Received')->dateTime('M j, Y H:i'),
                TextEntry::make('status')->badge()
                    ->state(fn ($record) => $record->is_spam ? 'Spam' : ($record->is_read ? 'Read' : 'New'))
                    ->color(fn ($state) => match ($state) { 'New' => 'warning', 'Spam' => 'danger', default => 'gray' }),
                TextEntry::make('trip.title')->label('Trip')->placeholder('—'),
                TextEntry::make('spam_reason')->label('Why it was marked as spam')->color('danger')->columnSpanFull()->visible(fn ($record) => $record->is_spam),
            ]),
            // One small label-over-value block per answer, in a grid, like the travelers of a booking.
            Section::make('Answers')->columns(['default' => 2, 'md' => 4])->visible(fn ($record) => ! empty($record->fields))
                ->schema(fn ($record) => collect($record->fields ?? [])->values()->map(function ($f, $i) {
                    $type = $f['type'] ?? '';
                    $text = trim((string) ($f['display'] ?? ''));
                    $entry = TextEntry::make('answer_'.$i)->label($f['label'] ?? 'Answer')->state($text)->placeholder('—');
                    if ($text !== '' && $type === 'email') {
                        $entry->url('mailto:'.$text)->copyable();
                    } elseif ($text !== '' && $type === 'tel') {
                        $entry->url('tel:'.preg_replace('/[^\d+]/', '', $text))->copyable();
                    }
                    // long answers (messages) get the whole row
                    if ($type === 'textarea' || mb_strlen($text) > 60 || str_contains($text, "\n")) {
                        // line breaks become <br>; "white-space: pre-line" on the whole entry would also turn the markup's own line breaks into a gap under the label
                        $entry->columnSpanFull()->html()->formatStateUsing(fn () => nl2br(e($text)))->extraAttributes(['style' => 'overflow-wrap:anywhere']);
                    }

                    return $entry;
                })->all()),
            Section::make('Technical details')->collapsed()->columns(2)->schema([
                TextEntry::make('ip')->label('IP address')->placeholder('—'),
                TextEntry::make('source_url')->label('Sent from page')->url(fn ($state) => $state, shouldOpenInNewTab: true)->placeholder('—'),
                TextEntry::make('user_agent')->label('Browser')->placeholder('—')->columnSpanFull()
                    ->formatStateUsing(fn (?string $state) => \App\Support\BrowserName::describe($state))
                    ->tooltip(fn (?string $state) => $state),   // the full text, for when it matters
            ]),
        ]);
    }
}
