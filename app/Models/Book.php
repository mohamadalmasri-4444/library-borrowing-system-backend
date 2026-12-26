<?php

namespace App\Models;

use Database\Factories\BookFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Book extends Model
{
    /** @use HasFactory<BookFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'category_id', 'title', 'author', 'description', 'rental_price', 'total_quantity',
    ];
    // reserved_quantity / borrowed_quantity are changed ONLY by InventoryService.

    /** Same defaults as the database, so a freshly created model is already complete. */
    protected $attributes = [
        'total_quantity' => 1,
        'reserved_quantity' => 0,
        'borrowed_quantity' => 0,
    ];

    protected $appends = ['available_quantity'];

    protected function casts(): array
    {
        return [
            'rental_price' => 'decimal:2',
            'total_quantity' => 'integer',
            'reserved_quantity' => 'integer',
            'borrowed_quantity' => 'integer',
        ];
    }

    public function getAvailableQuantityAttribute(): int
    {
        return $this->total_quantity - $this->reserved_quantity - $this->borrowed_quantity;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function requestItems(): HasMany
    {
        return $this->hasMany(BorrowingRequestItem::class);
    }

    public function inventoryMovements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public function favoritedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'favorites')->withTimestamps();
    }
}
