<?php

namespace App\Filament\Resources\EmailTemplates\Pages;

use App\Filament\Resources\EmailTemplates\EmailTemplateResource;
use App\Models\Payment;
use App\Payments\BookingMailer;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditEmailTemplate extends EditRecord
{
    protected static string $resource = EmailTemplateResource::class;

    public function getTitle(): string
    {
        return $this->record->name;
    }

    /** A real, paid payment to fill the example with: the latest one, or any. */
    private function samplePayment(): ?Payment
    {
        // the payment-page emails are shown with a payment that has no booking; every other email with a booking payment
        $q = Payment::with('booking');
        $q = str_contains((string) $this->record->key, 'pay_') ? $q->whereNull('booking_id')->where('kind', 'pay_page') : $q->whereNotNull('booking_id');

        return $q->orderByRaw("status = 'captured' desc")->latest('id')->first();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')->label('Preview')->icon('heroicon-o-eye')->color('gray')
                ->modalHeading('Preview (with your latest booking)')->modalWidth('4xl')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                ->modalContent(function () {
                    $p = $this->samplePayment();
                    if (! $p) {
                        return view('filament.email-html-preview', ['html' => '<p style="padding:24px;font-family:sans-serif">There is no booking yet to fill the preview with. Make a test booking first.</p>']);
                    }
                    $draft = $this->record->replicate()->fill($this->form->getState() ?: []);
                    [, $html] = BookingMailer::build($draft, $p);

                    return view('filament.email-html-preview', ['html' => $html]);
                }),
            Action::make('test')->label('Send me a test')->icon('heroicon-o-paper-airplane')->color('gray')
                ->modalHeading('Send this email to yourself?')->modalDescription(fn () => 'It goes to '.auth()->user()->email.', filled with your latest booking.')
                ->requiresConfirmation()
                ->action(function () {
                    $p = $this->samplePayment();
                    if (! $p) {
                        Notification::make()->title('Make a test booking first')->warning()->send();

                        return;
                    }
                    $this->save(shouldRedirect: false);
                    BookingMailer::sendTest($this->record->fresh(), $p, auth()->user()->email);
                    Notification::make()->title('Test email sent to '.auth()->user()->email)->success()->send();
                }),
            Action::make('reset')->label('Reset to the original wording')->icon('heroicon-o-arrow-uturn-left')->color('danger')
                ->requiresConfirmation()->modalDescription('Your changes to the subject, recipients and text of this email are replaced by the original.')
                ->action(function () {
                    $this->record->resetToDefault();
                    $this->fillForm();
                    Notification::make()->title('Back to the original wording')->success()->send();
                }),
        ];
    }
}
