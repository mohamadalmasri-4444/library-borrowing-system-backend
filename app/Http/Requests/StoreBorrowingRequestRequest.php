<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use Illuminate\Validation\Rule;

final class StoreBorrowingRequestRequest extends ApiFormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $maxItems = (int) config('library.max_items_per_request');
        $lastReturnDate = now()->addDays((int) config('library.max_borrow_days'))->toDateString();

        return [
            'delivery_address' => ['required', 'string', 'min:5', 'max:1000'],
            'location_details' => ['nullable', 'string', 'max:255'],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'payment_note' => ['nullable', 'string', 'max:1000'],

            // One copy of each book, each with its own return date.
            'items' => ['required', 'array', 'min:1', "max:{$maxItems}"],
            'items.*.book_id' => [
                'required', 'integer', 'distinct',
                Rule::exists('books', 'id')->whereNull('deleted_at'),
            ],
            'items.*.expected_return_date' => [
                'required', 'date_format:Y-m-d', 'after:today', "before_or_equal:{$lastReturnDate}",
            ],
        ];
    }
}
