<?php

// Texts of the in-app notifications (see App\Services\NotificationService).
// Placeholders: :number request number, :customer borrower name, :books book titles, :book one title,
// :amount payment amount, :days "3 days" (already formatted).
return [
    'days' => '{1} :count day|[2,*] :count days',

    'new_request' => [
        'title' => 'New borrowing request',
        'body' => 'A new borrowing request #:number arrived from :customer. Books: :books',
    ],

    'status_update' => [
        'preparing' => [
            'title' => 'Your request was approved',
            'body' => 'Your request #:number is being prepared.',
        ],
        'sent' => [
            'title' => 'Your request was sent',
            'body' => 'Your request #:number (:books) was sent and will reach you soon.',
        ],
        'received' => [
            'title' => 'Receipt confirmed',
            'body' => 'The receipt of your request #:number was confirmed. Please return the books on time.',
        ],
        'returned' => [
            'title' => 'Books returned',
            'body' => 'All the books of your request #:number were received back. Thank you.',
        ],
        'rejected' => [
            'title' => 'Your request was rejected',
            'body' => 'Sorry, your request #:number was rejected.',
        ],
        'cancelled' => [
            'title' => 'Your request was cancelled',
            'body' => 'Your request #:number was cancelled.',
        ],
    ],

    'payment_updated' => [
        'paid' => [
            'title' => 'Payment confirmed',
            'body' => 'The payment of :amount for your request #:number was confirmed.',
        ],
        'unpaid' => [
            'title' => 'Payment status changed',
            'body' => 'The payment status of your request #:number is now: unpaid.',
        ],
    ],

    'return_confirmed' => [
        'title' => 'Book received',
        'body' => 'The book ":book" from your request #:number was received back. Thank you.',
    ],

    'return_reminder' => [
        'upcoming' => [
            'title' => 'Return date reminder',
            'body' => ':days left to return the books of your request #:number: :books',
        ],
        'today' => [
            'title' => 'Return date is today',
            'body' => 'The books of your request #:number are due today: :books',
        ],
        'overdue' => [
            'title' => 'Return date has passed',
            'body' => 'The books of your request #:number are :days overdue: :books',
        ],
    ],
];
