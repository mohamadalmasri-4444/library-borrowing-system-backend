<?php

return [
    // ---- General / errors
    'success' => 'تمت العملية بنجاح',
    'validation_failed' => 'البيانات المدخلة غير صالحة',
    'unauthenticated' => 'يجب تسجيل الدخول للمتابعة',
    'forbidden' => 'ليس لديك صلاحية لتنفيذ هذا الإجراء',
    'not_found' => 'المورد المطلوب غير موجود',
    'method_not_allowed' => 'طريقة الطلب غير مسموحة',
    'too_many_requests' => 'عدد المحاولات كبير، يرجى المحاولة لاحقاً',
    'server_error' => 'حدث خطأ غير متوقع، يرجى المحاولة لاحقاً',

    // ---- Auth & profile
    'registered' => 'تم إنشاء الحساب بنجاح',
    'logged_in' => 'تم تسجيل الدخول بنجاح',
    'logged_out' => 'تم تسجيل الخروج بنجاح',
    'invalid_credentials' => 'رقم الموبايل أو كلمة المرور غير صحيحة',
    'profile_updated' => 'تم تحديث الملف الشخصي بنجاح',
    'language_updated' => 'تم تحديث اللغة بنجاح',
    'password_changed' => 'تم تغيير كلمة المرور بنجاح',
    'current_password_incorrect' => 'كلمة المرور الحالية غير صحيحة',
    'phone_invalid' => 'رقم الموبايل غير صالح، يجب أن يتكون من 8 إلى 15 رقماً',
    'phone_taken' => 'رقم الموبايل مسجّل مسبقاً',

    // ---- Catalog
    'category_not_found' => 'التصنيف غير موجود',
    'book_not_found' => 'الكتاب غير موجود',

    // ---- Favorites
    'favorite_added' => 'تمت إضافة الكتاب إلى المفضلة',
    'favorite_exists' => 'الكتاب موجود بالفعل في المفضلة',
    'favorite_removed' => 'تمت إزالة الكتاب من المفضلة',
    'favorite_not_found' => 'الكتاب غير موجود في المفضلة',

    // ---- Borrowing requests
    'borrowing_request_created' => 'تم إرسال طلب الاستعارة بنجاح',
    'borrowing_request_not_found' => 'طلب الاستعارة غير موجود',
    'book_unavailable' => 'الكتاب ":title" غير متوفر حالياً',
    'request_state_conflict' => 'لا يمكن تنفيذ هذا الإجراء على الطلب بحالته الحالية',

    // ---- Inventory
    'inventory_total_below_minimum' => 'لا يمكن أن تقل الكمية الإجمالية عن :minimum (المحجوز + المستعار)',
];
