<?php

namespace App\Enums;

/** Values stored in notifications.type (the mobile app / dashboard can pick an icon from it). */
enum NotificationType: string
{
    case NewRequest = 'new_request';
    case StatusUpdate = 'status_update';
    case PaymentUpdated = 'payment_updated';
    case ReturnConfirmed = 'return_confirmed';
    case ReturnReminder = 'return_reminder';
}
