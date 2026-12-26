<?php

namespace App\Enums;

enum ItemStatus: string
{
    case Pending = 'pending';
    case Borrowed = 'borrowed';
    case ReturnRequested = 'return_requested';
    case Returned = 'returned';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return __('enums.item_status.'.$this->value);
    }
}
