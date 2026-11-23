<?php

return [
    // mock = built-in fake bank page for development and tests; hbl = Himalayan Bank (needs UAT/live credentials)
    'gateway' => env('PAYMENT_GATEWAY', 'mock'),
    'currency' => 'USD',
    // the shared secret that signs the mock bank's callback
    'mock_secret' => env('PAYMENT_MOCK_SECRET', 'local-mock-secret'),
    // a payment still "initiated" is checked with the bank every 5 minutes from this many minutes after it was made ...
    'inquire_after_minutes' => 10,
    // ... until it is this old. If the bank has still not said it is paid, the payment is closed as "Payment not completed" (the customer left).
    'inquire_until_minutes' => 180,
    // Himalayan Bank (2C2P PACO). Everything is read from the .env file; no key belongs in the code or the repository (see .env.example).
    'hbl' => [
        'endpoint' => env('HBL_ENDPOINT', 'https://core.demo-paco.2c2p.com'),   // the demo (UAT) address; the live one comes from HBL
        'office_id' => env('HBL_OFFICE_ID'),
        'api_key' => env('HBL_API_KEY'),                                       // sent as the CompanyApiKey header; also the "audience" of what HBL sends back
        'encryption_key_id' => env('HBL_ENCRYPTION_KEY_ID'),                   // the "kid" of the encryption key HBL gave us
        'audience' => env('HBL_AUDIENCE', 'PacoAudience'),
        'issuer' => env('HBL_ISSUER', 'PacoIssuer'),
        'merchant_signing_private_key' => env('HBL_MERCHANT_SIGNING_PRIVATE_KEY'),
        'merchant_decryption_private_key' => env('HBL_MERCHANT_DECRYPTION_PRIVATE_KEY'),
        'paco_encryption_public_key' => env('HBL_PACO_ENCRYPTION_PUBLIC_KEY'),
        'paco_signing_public_key' => env('HBL_PACO_SIGNING_PUBLIC_KEY'),
        'language' => env('HBL_LANGUAGE', 'en-US'),
        'payment_type' => env('HBL_PAYMENT_TYPE', 'CC'),
        'payment_category' => env('HBL_PAYMENT_CATEGORY', 'ECOM'),
        'three_ds' => env('HBL_3DS', 'Y'),                                    // N = no 3-D Secure, Y = 3-D Secure (relaxed), Y-Strict = only when the card holder passes
        'timeout' => (int) env('HBL_TIMEOUT', 30),
        // HBL's own words for the state of a payment (PaymentStatusInfo.PaymentStatus, from the 2C2P Core Payment API guide, "Payment Status"):
        //   PCPS pre-stage (the customer is still on the payment page)   I initial (being authenticated / authorised)   P pending payment (pay later)
        //   A approved = paid (it can later be voided or settled)         S settled (the money is credited to us; only after A)
        //   V voided   R refunded   F rejected   E expired   C cancelled by the customer
        // Anything that is not listed here stays "pending", so a payment is never marked paid by a guess.
        'paid_statuses' => env('HBL_PAID_STATUSES', 'a,s'),
        'failed_statuses' => env('HBL_FAILED_STATUSES', 'f,e,v'),
        'cancelled_statuses' => env('HBL_CANCELLED_STATUSES', 'c'),
        // How long the customer has to pay on HBL's page; after that HBL expires the payment (status E). HBL's own default is 24 hours.
        'payment_expiry_minutes' => (int) env('HBL_PAYMENT_EXPIRY_MINUTES', 120),
        // Seconds HBL shows its own result page before sending the customer back to us (HBL's default is 10; 0 skips it).
        'auto_redirect_seconds' => (int) env('HBL_AUTO_REDIRECT_SECONDS', 3),
    ],
];
