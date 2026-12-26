<?php

declare(strict_types=1);

namespace App\Http\Requests;

final class LoginRequest extends ApiFormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:25'],
            'password' => ['required', 'string', 'max:72'],
            // Optional label of the device, shown in the token list (e.g. "Pixel 7").
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }
}
