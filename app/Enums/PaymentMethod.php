<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case BankTransfer = 'bank_transfer';
    case ShamCash = 'sham_cash';
    case Wallet = 'wallet';

    public function isCash(): bool
    {
        return $this === self::Cash;
    }

    public function label(): string
    {
        return __('enums.payment_method.'.$this->value);
    }
}
