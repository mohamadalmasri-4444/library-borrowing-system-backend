<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Phone numbers are the login identity, so they are always stored in one canonical form:
 * Latin digits, no spaces / dashes / brackets, optional leading "+".
 */
final class PhoneNumber
{
    /** 8 to 15 digits, optional leading "+". */
    public const PATTERN = '/^\+?[0-9]{8,15}$/';

    private const DIGITS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    public static function normalize(string $value): string
    {
        $value = strtr($value, self::DIGITS);

        return (string) preg_replace('/[\s\-\.\(\)]/u', '', $value);
    }
}
