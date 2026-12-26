<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\Language;
use App\Support\PhoneNumber;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class RegisterRequest extends ApiFormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'phone' => ['bail', 'required', 'string', 'regex:'.PhoneNumber::PATTERN, 'unique:users,phone'],
            'password' => ['required', 'string', 'confirmed', Password::defaults(), 'max:72'],
            'preferred_language' => ['nullable', Rule::enum(Language::class)],
        ];
    }
}
