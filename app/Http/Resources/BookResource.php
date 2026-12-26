<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Book;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Book */
final class BookResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $isOwner = (bool) $request->user()?->isOwner();

        return [
            'id' => $this->id,
            'title' => $this->title,
            'author' => $this->author,
            'description' => $this->description,
            'rental_price' => (float) $this->rental_price,
            'category_id' => (int) $this->category_id,
            'category' => CategoryResource::make($this->whenLoaded('category')),
            'available_quantity' => $this->available_quantity,
            'is_available' => $this->available_quantity > 0,
            // Present only when the query asked for it: is the book in the logged-in user's favorites?
            'is_favorite' => $this->when(
                array_key_exists('is_favorite', $this->resource->getAttributes()),
                fn () => (bool) $this->resource->getAttribute('is_favorite'),
            ),
            // Inventory internals are for the library owner only.
            'total_quantity' => $this->when($isOwner, fn () => $this->total_quantity),
            'reserved_quantity' => $this->when($isOwner, fn () => $this->reserved_quantity),
            'borrowed_quantity' => $this->when($isOwner, fn () => $this->borrowed_quantity),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
