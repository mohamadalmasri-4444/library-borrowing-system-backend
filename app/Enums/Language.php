<?php

namespace App\Enums;

enum Language: string
{
    case Ar = 'ar';
    case En = 'en';

    /** Text direction the client should use for this language. */
    public function direction(): string
    {
        return $this === self::Ar ? 'rtl' : 'ltr';
    }
}
