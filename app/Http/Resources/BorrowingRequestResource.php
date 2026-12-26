<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\BorrowingRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin BorrowingRequest */
final class BorrowingRequestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'delivery_address' => $this->delivery_address,
            'location_details' => $this->location_details,
            // Only loaded for the owner (he sees everybody's requests).
            'borrower' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'phone' => $this->user->phone,
            ]),
            'items' => BorrowingRequestItemResource::collection($this->whenLoaded('items')),
            'items_count' => $this->whenLoaded('items', fn () => $this->items->count()),
            'payment' => PaymentResource::make($this->whenLoaded('payment')),
            'total_amount' => $this->whenLoaded('payment', fn () => (float) $this->payment->amount),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'received_at' => $this->received_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
