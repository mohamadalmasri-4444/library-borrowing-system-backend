<?php

// Display names of the status values (the API returns both the code and the translated label).
return [
    'borrowing_request_status' => [
        'pending' => 'قيد المراجعة',
        'preparing' => 'قيد التحضير',
        'sent' => 'تم الإرسال',
        'received' => 'مستلمة',
        'returned' => 'تمت إعادة الكتب',
        'rejected' => 'مرفوض',
        'cancelled' => 'ملغى',
    ],
    'item_status' => [
        'pending' => 'بانتظار الإرسال',
        'borrowed' => 'مستعار',
        'return_requested' => 'طلب إرجاع',
        'returned' => 'تم الإرجاع',
        'cancelled' => 'ملغى',
    ],
    'payment_method' => [
        'cash' => 'نقداً عند التسليم',
        'bank_transfer' => 'حوالة بنكية',
        'sham_cash' => 'شام كاش',
        'wallet' => 'المحفظة الإلكترونية',
    ],
    'payment_status' => [
        'unpaid' => 'غير مدفوع',
        'paid' => 'مدفوع',
    ],
];
