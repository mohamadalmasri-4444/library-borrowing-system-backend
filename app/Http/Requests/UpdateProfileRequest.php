<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\Language;
use App\Support\PhoneNumber;
use Illuminate\Validation\Rule;

final class UpdateProfileRequest extends ApiFormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:150'],
            'phone' => [
                'bail', 'sometimes', 'required', 'string', 'regex:'.PhoneNumber::PATTERN,
                Rule::unique('users', 'phone')->ignore($this->user()->id),
            ],
            'preferred_language' => ['sometimes', 'required', Rule::enum(Language::class)],
        ];
    }
}
