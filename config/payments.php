<?php

return [
    // mock = built-in fake bank page for development and tests; hbl = Himalayan Bank (needs UAT/live credentials)
    'gateway' => env('PAYMENT_GATEWAY', 'mock'),
    'currency' => 'USD',
    // the shared secret that signs the mock bank's callback
    'mock_secret' => env('PAYMENT_MOCK_SECRET', 'local-mock-secret'),
    // payments still "initiated" after this many minutes are checked with the bank
    'inquire_after_minutes' => 10,
    'inquire_max_attempts' => 12,
    'hbl' => [
        'office_id' => env('HBL_OFFICE_ID'),
        'access_token' => env('HBL_ACCESS_TOKEN'),
        'endpoint' => env('HBL_ENDPOINT', 'https://core.demo-paco.2c2p.com'),
        'private_key_jws' => env('HBL_PRIVATE_KEY_JWS'),
        'private_key_jwe' => env('HBL_PRIVATE_KEY_JWE'),
        'three_ds' => env('HBL_3DS', 'N'),
    ],
];
