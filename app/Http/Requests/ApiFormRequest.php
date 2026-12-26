<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base class of every API request:
 *  - phone numbers are normalized BEFORE validation (so "٠٩٨٨ 123 456" == "0988123456");
 *  - field names inside error messages are translated (lang/{ar,en}/attributes.php);
 *  - failures are turned into our JSON envelope by the exception handler (bootstrap/app.php).
 */
abstract class ApiFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        $attributes = trans('attributes');

        return is_array($attributes) ? $attributes : [];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'phone.regex' => __('messages.phone_invalid'),
            'phone.unique' => __('messages.phone_taken'),
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('phone'))) {
            $this->merge(['phone' => PhoneNumber::normalize($this->input('phone'))]);
        }
    }
}
