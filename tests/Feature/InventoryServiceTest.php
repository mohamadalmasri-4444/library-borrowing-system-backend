<?php

namespace Tests\Feature;

use App\Enums\ItemStatus;
use App\Exceptions\BusinessException;
use App\Models\Book;
use App\Models\BorrowingRequest;
use App\Models\BorrowingRequestItem;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryServiceTest extends TestCase
{
    use RefreshDatabase;

    private InventoryService $inventory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->inventory = app(InventoryService::class);
    }

    /** A pending request with one item (one copy) per given book. */
    private function requestFor(Book ...$books): BorrowingRequest
    {
        $request = BorrowingRequest::factory()->create();

        foreach ($books as $book) {
            BorrowingRequestItem::factory()->for($request, 'borrowingRequest')->for($book)->create();
        }

        return $request;
    }

    private function assertStock(Book $book, int $reserved, int $borrowed, int $available): void
    {
        $book->refresh();

        $this->assertSame($reserved, $book->reserved_quantity, 'reserved_quantity');
        $this->assertSame($borrowed, $book->borrowed_quantity, 'borrowed_quantity');
        $this->assertSame($available, $book->available_quantity, 'available_quantity');
    }

    // ------------------------------------------------------------------ reserve

    public function test_reserve_holds_one_copy_and_records_the_movement(): void
    {
        $book = Book::factory()->create(['total_quantity' => 3]);
        $request = $this->requestFor($book);
        $actor = User::factory()->create();

        $this->inventory->reserve($request, $actor);

        $this->assertStock($book, reserved: 1, borrowed: 0, available: 2);
        $this->assertDatabaseHas('inventory_movements', [
            'book_id' => $book->id,
            'borrowing_request_id' => $request->id,
            'actor_user_id' => $actor->id,
            'movement_type' => 'reserve',
            'quantity_change' => -1,
        ]);
    }

    public function test_reserve_is_all_or_nothing(): void
    {
        $free = Book::factory()->create(['total_quantity' => 1]);
        $taken = Book::factory()->create(['total_quantity' => 1, 'reserved_quantity' => 1]);
        $request = $this->requestFor($free, $taken);

        try {
            $this->inventory->reserve($request);
            $this->fail('A BusinessException was expected.');
        } catch (BusinessException $e) {
            $this->assertStringContainsString($taken->title, $e->getMessage());
        }

        $this->assertStock($free, reserved: 0, borrowed: 0, available: 1);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_the_last_copy_cannot_be_reserved_twice(): void
    {
        $book = Book::factory()->create(['total_quantity' => 1]);

        $this->inventory->reserve($this->requestFor($book));

        $this->expectException(BusinessException::class);
        $this->inventory->reserve($this->requestFor($book));
    }

    public function test_a_deleted_book_cannot_be_reserved(): void
    {
        $book = Book::factory()->create();
        $request = $this->requestFor($book);
        $book->delete();

        $this->expectException(BusinessException::class);
        $this->inventory->reserve($request);
    }

    // ------------------------------------------------------------------ release

    public function test_release_gives_the_copies_back_and_cancels_the_items(): void
    {
        $book = Book::factory()->create(['total_quantity' => 3]);
        $request = $this->requestFor($book);
        $this->inventory->reserve($request);

        $this->inventory->release($request);

        $this->assertStock($book, reserved: 0, borrowed: 0, available: 3);
        $this->assertSame(ItemStatus::Cancelled, $request->items()->first()->item_status);
        $this->assertDatabaseHas('inventory_movements', ['book_id' => $book->id, 'movement_type' => 'release', 'quantity_change' => 1]);
    }

    public function test_release_works_even_if_the_book_was_deleted_meanwhile(): void
    {
        $book = Book::factory()->create(['total_quantity' => 2]);
        $request = $this->requestFor($book);
        $this->inventory->reserve($request);
        $book->delete();

        $this->inventory->release($request);

        $this->assertSame(0, Book::withTrashed()->find($book->id)->reserved_quantity);
    }

    public function test_a_request_cannot_be_released_twice(): void
    {
        $request = $this->requestFor(Book::factory()->create());
        $this->inventory->reserve($request);
        $this->inventory->release($request);

        $this->expectException(BusinessException::class);
        $this->inventory->release($request);
    }

    // ------------------------------------------------------------------ ship

    public function test_ship_moves_the_copies_from_reserved_to_borrowed(): void
    {
        $book = Book::factory()->create(['total_quantity' => 3]);
        $request = $this->requestFor($book);
        $this->inventory->reserve($request);

        $this->inventory->ship($request);

        $this->assertStock($book, reserved: 0, borrowed: 1, available: 2);
        $this->assertSame(ItemStatus::Borrowed, $request->items()->first()->item_status);
        $this->assertDatabaseHas('inventory_movements', ['book_id' => $book->id, 'movement_type' => 'ship', 'quantity_change' => 0]);
    }

    public function test_a_request_cannot_be_shipped_twice_or_released_after_shipping(): void
    {
        $book = Book::factory()->create(['total_quantity' => 3]);
        $request = $this->requestFor($book);
        $this->inventory->reserve($request);
        $this->inventory->ship($request);

        foreach (['ship', 'release'] as $action) {
            try {
                $this->inventory->{$action}($request);
                $this->fail("{$action} should have been refused.");
            } catch (BusinessException) {
                // expected
            }
        }

        $this->assertStock($book, reserved: 0, borrowed: 1, available: 2);
    }

    // ------------------------------------------------------------------ confirmReturn

    public function test_returning_books_one_by_one_closes_the_request_only_at_the_last_one(): void
    {
        $a = Book::factory()->create(['total_quantity' => 2]);
        $b = Book::factory()->create(['total_quantity' => 2]);
        $request = $this->requestFor($a, $b);
        $this->inventory->reserve($request);
        $this->inventory->ship($request);

        [$first, $second] = $request->items()->orderBy('book_id')->get()->all();

        $this->assertFalse($this->inventory->confirmReturn($first));
        $this->assertStock($a, reserved: 0, borrowed: 0, available: 2);
        $this->assertStock($b, reserved: 0, borrowed: 1, available: 1);
        $this->assertSame(ItemStatus::Returned, $first->item_status);
        $this->assertTrue($first->actual_return_date->isToday());

        $this->assertTrue($this->inventory->confirmReturn($second));
        $this->assertStock($b, reserved: 0, borrowed: 0, available: 2);
        $this->assertDatabaseHas('inventory_movements', ['book_id' => $b->id, 'movement_type' => 'return', 'quantity_change' => 1]);
    }

    public function test_only_a_borrowed_item_can_be_returned(): void
    {
        $request = $this->requestFor(Book::factory()->create());
        $this->inventory->reserve($request);
        $pending = $request->items()->first();

        $this->expectException(BusinessException::class);
        $this->inventory->confirmReturn($pending);
    }

    public function test_an_item_cannot_be_returned_twice(): void
    {
        $request = $this->requestFor(Book::factory()->create());
        $this->inventory->reserve($request);
        $this->inventory->ship($request);
        $item = $request->items()->first();
        $this->inventory->confirmReturn($item);

        $this->expectException(BusinessException::class);
        $this->inventory->confirmReturn($item);
    }

    // ------------------------------------------------------------------ adjustTotal

    public function test_total_quantity_can_grow_and_shrink_with_a_recorded_movement(): void
    {
        $book = Book::factory()->create(['total_quantity' => 5, 'reserved_quantity' => 1, 'borrowed_quantity' => 1]);
        $owner = User::factory()->owner()->create();

        $this->inventory->adjustTotal($book, 8, $owner, 'New delivery');
        $this->assertSame(8, $book->refresh()->total_quantity);
        $this->assertDatabaseHas('inventory_movements', [
            'book_id' => $book->id, 'movement_type' => 'manual_adjustment', 'quantity_change' => 3,
            'actor_user_id' => $owner->id, 'notes' => 'New delivery',
        ]);

        $this->inventory->adjustTotal($book, 2, $owner);
        $this->assertSame(2, $book->refresh()->total_quantity);
        $this->assertDatabaseHas('inventory_movements', ['book_id' => $book->id, 'movement_type' => 'manual_adjustment', 'quantity_change' => -6]);
    }

    public function test_total_quantity_cannot_go_below_reserved_plus_borrowed(): void
    {
        $book = Book::factory()->create(['total_quantity' => 5, 'reserved_quantity' => 2, 'borrowed_quantity' => 1]);

        try {
            $this->inventory->adjustTotal($book, 2);
            $this->fail('A BusinessException was expected.');
        } catch (BusinessException $e) {
            $this->assertStringContainsString('3', $e->getMessage());
        }

        $this->assertSame(5, $book->refresh()->total_quantity);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_an_unchanged_total_records_nothing(): void
    {
        $book = Book::factory()->create(['total_quantity' => 5]);

        $this->inventory->adjustTotal($book, 5);

        $this->assertDatabaseCount('inventory_movements', 0);
    }

    // ------------------------------------------------------------------ whole life

    public function test_the_stock_formula_holds_through_the_whole_life_of_a_request(): void
    {
        $book = Book::factory()->create(['total_quantity' => 2]);
        $request = $this->requestFor($book);

        $this->inventory->reserve($request);
        $this->assertStock($book, 1, 0, 1);

        $this->inventory->ship($request);
        $this->assertStock($book, 0, 1, 1);

        $this->inventory->confirmReturn($request->items()->first());
        $this->assertStock($book, 0, 0, 2);

        // reserve (-1) + ship (0) + return (+1) = back to the starting stock
        $this->assertSame(0, (int) $book->inventoryMovements()->sum('quantity_change'));
    }
}
