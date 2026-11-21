<?php

namespace App\Forms;

/**
 * The wording of the three forms that send email (trip inquiry, private trip, contact): the on-screen thank-you, the admin
 * email and the email to the traveller. The email layout (logo, REF ID, details, footer) is in views/emails/form-notification.
 * Only the text above the details lives here, so staff can edit it in Forms.
 */
class DefaultMessages
{
    private const SIGN = '<p>Kind regards,<br><strong>Sales and Operations Team</strong><br>Ace the Himalaya</p>';

    /** @return array{success_title: string, success_message: string, admin: array{subject: string, message: string}, confirmation: array{subject: string, message: string}}|null */
    public static function for(string $slug): ?array
    {
        return match ($slug) {
            'trip-inquiry' => [
                'success_title' => 'Thank you, {full_name}',
                'success_message' => 'Your inquiry about {trip} has been sent to our team. We will shortly reply with all the answers you need. A copy of your details is on its way to your inbox.',
                'admin' => [
                    'subject' => 'Inquiry for {trip} Ref: ATH-{entry_id}',
                    'message' => '<p>Dear Administrator,</p><p>You have a new quick inquiry for <strong>{trip}</strong>. Please review the details below and reply to the traveller.</p>',
                ],
                'confirmation' => [
                    'subject' => 'Thank you for your inquiry about {trip} Ref: ATH-{entry_id}',
                    'message' => '<p>Dear {full_name},</p><p>Thank you for getting in touch with Ace the Himalaya. Your query has been successfully submitted to our team. We will shortly reply with all the answers you need.</p><p>Have an adventurous day!</p>'.self::SIGN,
                ],
            ],
            'contact' => [
                'success_title' => 'Message sent',
                'success_message' => 'Thank you, {full_name}. We have received your message and will reply shortly. A copy of your details is on its way to your inbox.',
                'admin' => [
                    'subject' => 'Contact inquiry Ref: ATH-{entry_id}',
                    'message' => '<p>Dear Administrator,</p><p>Someone sent a message through the <strong>Contact us</strong> page. Please review the details below and reply.</p>',
                ],
                'confirmation' => [
                    'subject' => 'Thank you for contacting Ace the Himalaya Ref: ATH-{entry_id}',
                    'message' => '<p>Dear {full_name},</p><p>Thank you for contacting Ace the Himalaya. Your message has been successfully submitted to our team. We will shortly reply with all the answers you need.</p><p>Have an adventurous day!</p>'.self::SIGN,
                ],
            ],
            'private-trip' => [
                'success_title' => 'Request received',
                'success_message' => 'Thank you, {full_name}. Your private trip request for {trip} has been sent to our team. We will shortly reply with all the information about the final booking and payment. A copy of your details is on its way to your inbox.',
                'admin' => [
                    'subject' => 'Private trip inquiry for {trip} Ref: ATH-{entry_id}',
                    'message' => '<p>Dear Administrator,</p><p>A traveller asked for a <strong>private trip</strong> on <strong>{trip}</strong>. Please review the details below and send a quote.</p>',
                ],
                'confirmation' => [
                    'subject' => 'Thank you for your private trip inquiry about {trip} Ref: ATH-{entry_id}',
                    'message' => '<p>Dear {full_name},</p><p>Thank you for getting in touch with Ace the Himalaya. Your pre-booking information for a private trip has been successfully submitted to Ace the Himalaya sales team for further processing. A member of our team will contact you shortly with all the information regarding final booking and payment methods.</p><p>We look forward to assisting you with your booking also seeing you travel with Ace the Himalaya soon!</p>'.self::SIGN,
                ],
            ],
            default => null,
        };
    }

    /** Writes this wording into a form that already exists (its settings and its two notifications). */
    public static function apply(\App\Models\Form $form): void
    {
        if (! ($d = self::for($form->slug))) {
            return;
        }
        $form->update(['settings' => array_merge((array) $form->settings, ['success_title' => $d['success_title'], 'success_message' => $d['success_message']])]);
        foreach (['admin', 'confirmation'] as $type) {
            $form->notifications()->where('type', $type)->update([
                'subject' => $d[$type]['subject'],
                'message' => $d[$type]['message'],
                // the traveller's email comes from a notification-only address: replies are not expected there
                'reply_to' => $type === 'admin' ? '{email}' : null,
            ]);
        }
    }
}
