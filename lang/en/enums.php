<?php

// Display names of the status values (the API returns both the code and the translated label).
return [
    'borrowing_request_status' => [
        'pending' => 'Pending review',
        'preparing' => 'Preparing',
        'sent' => 'Sent',
        'received' => 'Received',
        'returned' => 'Returned',
        'rejected' => 'Rejected',
        'cancelled' => 'Cancelled',
    ],
    'item_status' => [
        'pending' => 'Waiting to be sent',
        'borrowed' => 'Borrowed',
        'return_requested' => 'Return requested',
        'returned' => 'Returned',
        'cancelled' => 'Cancelled',
    ],
    'payment_method' => [
        'cash' => 'Cash on delivery',
        'bank_transfer' => 'Bank transfer',
        'sham_cash' => 'Sham Cash',
        'wallet' => 'Electronic Wallet',
    ],
    'payment_status' => [
        'unpaid' => 'Unpaid',
        'paid' => 'Paid',
    ],
];
