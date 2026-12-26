<?php

namespace App\Enums;

enum BorrowingRequestStatus: string
{
    case Pending = 'pending';
    case Preparing = 'preparing';
    case Sent = 'sent';
    case Received = 'received';
    case Returned = 'returned';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    /** Text shown to the user, in the language of the current request (lang/{ar,en}/enums.php). */
    public function label(): string
    {
        return __('enums.borrowing_request_status.'.$this->value);
    }

    /** Requests still in progress ("current requests" tab). @return list<string> */
    public static function activeValues(): array
    {
        return [self::Pending->value, self::Preparing->value, self::Sent->value, self::Received->value];
    }

    /** Finished requests ("archive" tab). @return list<string> */
    public static function archiveValues(): array
    {
        return [self::Returned->value, self::Rejected->value, self::Cancelled->value];
    }
}
