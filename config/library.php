<?php

// Read .env values here (not with env() elsewhere) so `config:cache` keeps working.
return [
    'owner' => [
        'name' => env('OWNER_NAME', 'Library Owner'),
        'phone' => env('OWNER_PHONE'),
        'password' => env('OWNER_PASSWORD'),
    ],

    // Business limits of a borrowing request (documented in the SRS).
    'max_borrow_days' => (int) env('MAX_BORROW_DAYS', 30),
    'max_items_per_request' => (int) env('MAX_ITEMS_PER_REQUEST', 10),
];
