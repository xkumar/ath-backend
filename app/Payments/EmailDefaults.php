<?php

namespace App\Payments;

/** What each booking email says until someone edits it in the dashboard. */
class EmailDefaults
{
    public const KEYS = ['booking_paid', 'staff_booking_paid', 'payment_failed', 'staff_payment_failed', 'pay_receipt', 'staff_pay_paid', 'staff_pay_failed'];

    public static function get(string $key): array
    {
        return self::all()[$key] ?? throw new \InvalidArgumentException("Unknown email template: $key");
    }

    public static function all(): array
    {
        return [
            'booking_paid' => [
                'key' => 'booking_paid', 'name' => 'Booking confirmation (to the traveler)', 'audience' => 'customer', 'is_active' => true,
                'description' => 'Sent to the lead traveler as soon as the bank confirms the deposit. It is their receipt.',
                'to' => '{email}', 'reply_to' => '{admin_email}',
                'subject' => 'Your deposit is received: {trip}',
                'body' => '<h2>Thank you, {first_name}. Your trip is reserved.</h2>'
                    .'<p>We received your deposit for <strong>{trip}</strong>. A member of our team will be in touch within 24 hours with the next steps. Please keep this email as your receipt.</p>'
                    .'{all_details_masked}'
                    .'<p>The balance of <strong>{balance}</strong> is paid at your pre-trip meeting in Kathmandu, or online later. For your safety, passport numbers are partly hidden in this email.</p>'
                    .'<p>Questions? Just reply to this email and it reaches our team.</p>',
            ],
            'staff_booking_paid' => [
                'key' => 'staff_booking_paid', 'name' => 'New booking alert (to your team)', 'audience' => 'staff', 'is_active' => true,
                'description' => 'Sent to your team when a deposit is paid. It carries every detail of the booking.',
                'to' => '{admin_email}', 'reply_to' => '{email}',
                'subject' => 'New booking {booking_reference}: {trip}, {pax} traveler(s), {start_date}',
                'body' => '<h2>New paid booking {booking_reference}</h2>'
                    .'<p><strong>{lead_name}</strong> paid the deposit for <strong>{trip}</strong>, {dates}, {pax} traveler(s).</p>'
                    .'{all_details}'
                    .'{booking_button}',
            ],
            'payment_failed' => [
                'key' => 'payment_failed', 'name' => 'Payment did not go through (to the traveler)', 'audience' => 'customer', 'is_active' => true,
                'description' => 'Sent to the lead traveler when the bank declines or the customer cancels the payment. It tells them we have their details and will contact them.',
                'to' => '{email}', 'reply_to' => '{admin_email}',
                'subject' => 'We have your information: {trip}',
                'body' => '<h2>We have your information</h2>'
                    .'<p>Hi {first_name}, thank you for booking <strong>{trip}</strong> ({dates}). Your deposit payment did not go through, and <strong>no money was taken</strong>.</p>'
                    .'<p>We have all the details you entered, so you do not need to fill in the form again. Our team will contact you shortly with an alternative payment method.</p>'
                    .'<p>Questions? Just reply to this email and it reaches our team.</p>',
            ],
            'staff_payment_failed' => [
                'key' => 'staff_payment_failed', 'name' => 'Payment failed: follow up (to your team)', 'audience' => 'staff', 'is_active' => true,
                'description' => 'Sent to your team when a traveler\'s payment is declined or cancelled, so someone can contact them with another way to pay.',
                'to' => '{admin_email}', 'reply_to' => '{email}',
                'subject' => 'Follow up needed: {trip}, {lead_name}, payment failed',
                'body' => '<h2>Payment failed: please contact {lead_name}</h2>'
                    .'<p><strong>{lead_name}</strong> filled in the booking form for <strong>{trip}</strong>, {dates}, {pax} traveler(s), but the deposit payment did not go through. {failure_reason}</p>'
                    .'<p>They were told that our team will contact them with an alternative payment method. Nothing was charged and no seats were taken.</p>'
                    .'{all_details}'
                    .'{booking_button}',
            ],
            'pay_receipt' => [
                'key' => 'pay_receipt', 'name' => 'Payment receipt (to the payer, /pay/ page)', 'audience' => 'customer', 'is_active' => true,
                'description' => 'Sent to the person who paid on the payment page (a payment with no booking) as soon as the bank confirms it. It is their receipt.',
                'to' => '{email}', 'reply_to' => '{admin_email}',
                'subject' => 'Your payment is received: {paid}',
                'body' => '<h2>Thank you, {first_name}. We received your payment.</h2>'
                    .'<p>We received your payment of <strong>{paid}</strong> for <strong>{purpose}</strong>. Please keep this email as your receipt.</p>'
                    .'{payment_details}'
                    .'<p>Questions? Just reply to this email and it reaches our team.</p>',
            ],
            'staff_pay_paid' => [
                'key' => 'staff_pay_paid', 'name' => 'Payment received alert (to your team, /pay/ page)', 'audience' => 'staff', 'is_active' => true,
                'description' => 'Sent to your team when a payment made on the payment page is confirmed by the bank.',
                'to' => '{admin_email}', 'reply_to' => '{email}',
                'subject' => 'Payment received {payment_reference}: {paid}, {lead_name}',
                'body' => '<h2>Payment received: {paid}</h2>'
                    .'<p><strong>{lead_name}</strong> ({email}) paid <strong>{paid}</strong> ({amount} plus {fee} card fee) for <strong>{purpose}</strong>.</p>'
                    .'<p>{remarks}</p>'
                    .'{payment_details}'
                    .'{payment_button}',
            ],
            'staff_pay_failed' => [
                'key' => 'staff_pay_failed', 'name' => 'Payment did not go through (to your team, /pay/ page)', 'audience' => 'staff', 'is_active' => true,
                'description' => 'Sent to your team when a payment on the payment page is declined or cancelled. The payer is not emailed.',
                'to' => '{admin_email}', 'reply_to' => '{email}',
                'subject' => 'Payment did not go through: {lead_name}, {purpose}',
                'body' => '<h2>A payment did not go through</h2>'
                    .'<p><strong>{lead_name}</strong> ({email}) tried to pay <strong>{paid}</strong> for <strong>{purpose}</strong>, but it did not go through. {failure_reason}</p>'
                    .'<p>Nothing was charged.</p>'
                    .'<p>{remarks}</p>'
                    .'{payment_details}'
                    .'{payment_button}',
            ],
        ];
    }

    /** The tags an editor can use, grouped for the help box. */
    public static function tagHelp(): array
    {
        return [
            'Whole sections (every detail)' => [
                '{all_details}' => 'Everything: booking, travelers (full), extras, price and payment',
                '{all_details_masked}' => 'The same, with passport numbers partly hidden (for the traveler)',
                '{booking_details}' => 'Reference, trip, dates, group size, how they found us, notes',
                '{travelers}' => 'Every traveler: name, email, phone, gender, birth date, nationality, passport',
                '{travelers_masked}' => 'The same with passport numbers partly hidden',
                '{addons}' => 'Chosen extras',
                '{price_breakdown}' => 'Price per person, extras, discount, total, deposit, fee, balance',
                '{payment_details}' => 'Payment reference, bank reference, status, amount, date',
            ],
            'Buttons' => [
                '{booking_button}' => 'Gold button to the booking in the dashboard (for your team)',
                '{payment_button}' => 'Gold button to the payment in the dashboard (for your team)',
                '{retry_button}' => 'Gold button back to the trip page (to try booking again)',
            ],
            'Single values' => [
                '{booking_reference}' => 'ATH-XXXXXX', '{payment_reference}' => 'PAY-...', '{lead_name}' => '', '{first_name}' => '', '{email}' => 'Lead traveler email',
                '{phone}' => '', '{nationality}' => 'Lead traveler nationality', '{trip}' => 'Trip name', '{dates}' => 'Mar 1, 2027 to Mar 14, 2027', '{start_date}' => '', '{end_date}' => '',
                '{pax}' => 'Number of travelers', '{total}' => 'Trip total', '{deposit}' => 'Deposit', '{fee}' => 'Card processing fee', '{paid}' => 'Card total (amount plus card fee)',
                '{balance}' => 'Balance still due', '{promo_code}' => '', '{source}' => 'How they found us', '{notes}' => 'Notes from the traveler', '{failure_reason}' => 'Why the payment failed',
                '{purpose}' => 'What the payment is for', '{amount}' => 'The amount before the card fee', '{remarks}' => 'Remarks of the payer (payment page only)',
                '{booking_url}' => 'Dashboard link', '{trip_url}' => 'Trip page link', '{admin_email}' => 'Team address from Ace settings', '{site_name}' => '',
            ],
        ];
    }
}
