<?php

namespace Database\Factories;

use App\Enums\ItemStatus;
use App\Models\Book;
use App\Models\BorrowingRequest;
use App\Models\BorrowingRequestItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BorrowingRequestItem>
 */
class BorrowingRequestItemFactory extends Factory
{
    protected $model = BorrowingRequestItem::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'borrowing_request_id' => BorrowingRequest::factory(),
            'book_id' => Book::factory(),
            'price_at_request' => 10,
            'expected_return_date' => now()->addDays(7)->toDateString(),
        ];
    }

    public function status(ItemStatus $status): static
    {
        return $this->state(fn () => ['item_status' => $status]);
    }

    public function dueOn(string $date): static
    {
        return $this->state(fn () => ['expected_return_date' => $date]);
    }
}
