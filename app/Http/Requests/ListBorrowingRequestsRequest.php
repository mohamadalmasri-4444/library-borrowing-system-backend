<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\BorrowingRequestStatus;
use Illuminate\Validation\Rule;

final class ListBorrowingRequestsRequest extends ApiFormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(BorrowingRequestStatus::class)],
            // active = still in progress, archive = finished (returned / rejected / cancelled)
            'scope' => ['nullable', Rule::in(['active', 'archive'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => array_filter(['nullable', 'date_format:Y-m-d', $this->filled('from') ? 'after_or_equal:from' : null]),
            // owner only (ignored for a borrower)
            'user_id' => ['nullable', 'integer'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }
}
