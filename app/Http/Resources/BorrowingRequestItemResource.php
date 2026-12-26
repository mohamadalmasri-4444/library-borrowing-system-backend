<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\ItemStatus;
use App\Models\BorrowingRequestItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin BorrowingRequestItem */
final class BorrowingRequestItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'book' => $this->whenLoaded('book', fn () => [
                'id' => $this->book->id,
                'title' => $this->book->title,
                'author' => $this->book->author,
            ]),
            'price_at_request' => (float) $this->price_at_request,
            'expected_return_date' => $this->expected_return_date->toDateString(),
            'actual_return_date' => $this->actual_return_date?->toDateString(),
            'item_status' => $this->item_status->value,
            'item_status_label' => $this->item_status->label(),
            // Borrowed and the return date has passed (the day itself is not late yet).
            'is_overdue' => $this->item_status === ItemStatus::Borrowed
                && $this->expected_return_date->lt(today()),
        ];
    }
}
