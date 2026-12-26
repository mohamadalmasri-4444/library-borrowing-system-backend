<?php

// Texts of the in-app notifications (see App\Services\NotificationService).
// Placeholders: :number request number, :customer borrower name, :books book titles, :book one title,
// :amount payment amount, :days "3 أيام" (already formatted).
return [
    'days' => '{1} يوم واحد|{2} يومان|[3,10] :count أيام|[11,*] :count يوماً',

    'new_request' => [
        'title' => 'طلب استعارة جديد',
        'body' => 'وصل طلب استعارة جديد رقم :number من :customer. الكتب: :books',
    ],

    'status_update' => [
        'preparing' => [
            'title' => 'تمت الموافقة على طلبك',
            'body' => 'طلبك رقم :number قيد التحضير الآن.',
        ],
        'sent' => [
            'title' => 'تم إرسال طلبك',
            'body' => 'تم إرسال طلبك رقم :number (:books) وسيصلك قريباً.',
        ],
        'received' => [
            'title' => 'تم تأكيد الاستلام',
            'body' => 'تم تأكيد استلام طلبك رقم :number. لا تنس إرجاع الكتب في موعدها.',
        ],
        'returned' => [
            'title' => 'تم إرجاع كتب الطلب',
            'body' => 'تم استلام جميع كتب طلبك رقم :number. شكراً لك.',
        ],
        'rejected' => [
            'title' => 'تم رفض طلبك',
            'body' => 'نعتذر، تم رفض طلبك رقم :number.',
        ],
        'cancelled' => [
            'title' => 'تم إلغاء طلبك',
            'body' => 'تم إلغاء طلبك رقم :number.',
        ],
    ],

    'payment_updated' => [
        'paid' => [
            'title' => 'تم تأكيد الدفع',
            'body' => 'تم تأكيد دفع طلبك رقم :number بمبلغ :amount.',
        ],
        'unpaid' => [
            'title' => 'تم تعديل حالة الدفع',
            'body' => 'أصبحت حالة الدفع لطلبك رقم :number: غير مدفوع.',
        ],
    ],

    'return_confirmed' => [
        'title' => 'تم استلام الكتاب',
        'body' => 'تم استلام الكتاب ":book" من طلبك رقم :number. شكراً لك.',
    ],

    'return_reminder' => [
        'upcoming' => [
            'title' => 'تذكير بموعد الإرجاع',
            'body' => 'تبقّى :days على موعد إرجاع كتب طلبك رقم :number: :books',
        ],
        'today' => [
            'title' => 'اليوم موعد الإرجاع',
            'body' => 'موعد إرجاع كتب طلبك رقم :number هو اليوم: :books',
        ],
        'overdue' => [
            'title' => 'تأخّر موعد الإرجاع',
            'body' => 'مضى :days على موعد إرجاع كتب طلبك رقم :number: :books',
        ],
    ],
];
