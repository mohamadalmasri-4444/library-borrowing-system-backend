<?php

namespace App\Models;

use App\Enums\ItemStatus;
use Database\Factories\BorrowingRequestItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BorrowingRequestItem extends Model
{
    /** @use HasFactory<BorrowingRequestItemFactory> */
    use HasFactory;

    // One copy of a book per item: there is no quantity column.
    protected $fillable = ['borrowing_request_id', 'book_id', 'price_at_request', 'expected_return_date'];
    // item_status / actual_return_date are changed by InventoryService only.

    /** Same default as the database. */
    protected $attributes = [
        'item_status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'price_at_request' => 'decimal:2',
            'expected_return_date' => 'date',
            'actual_return_date' => 'date',
            'item_status' => ItemStatus::class,
        ];
    }

    public function borrowingRequest(): BelongsTo
    {
        return $this->belongsTo(BorrowingRequest::class);
    }

    public function book(): BelongsTo
    {
        // keep archived requests readable even if the book was soft-deleted
        return $this->belongsTo(Book::class)->withTrashed();
    }

    public function inventoryMovements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }
}
