<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\InventoryMovementType;
use App\Enums\ItemStatus;
use App\Exceptions\BusinessException;
use App\Models\Book;
use App\Models\BorrowingRequest;
use App\Models\BorrowingRequestItem;
use App\Models\InventoryMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The ONLY place that changes the stock of a book (reserved_quantity / borrowed_quantity / total_quantity)
 * and the only place that writes inventory_movements.
 *
 *   available = total_quantity - reserved_quantity - borrowed_quantity      (never below 0)
 *
 * Every public method:
 *   - runs inside its own transaction (safe to call with or without an outer one);
 *   - locks the rows it changes (books are always locked in ascending id order: no deadlocks);
 *   - is all-or-nothing and refuses to run twice for the same items (BusinessException 409);
 *   - writes one inventory_movements row per copy, with quantity_change = change of the AVAILABLE quantity.
 *
 * It moves ITEMS (one copy of one book). It does NOT change the status of the request itself
 * (pending / preparing / sent ...): that belongs to the code that runs the request workflow.
 *
 * Life of one copy:
 *   reserve   (request created)          reserved +1                    available -1   item: pending
 *   release   (request rejected/cancelled) reserved -1                  available +1   item: pending  -> cancelled
 *   ship      (request sent)             reserved -1, borrowed +1       available  0   item: pending  -> borrowed
 *   confirmReturn (owner got the book)   borrowed -1                    available +1   item: borrowed -> returned
 */
final class InventoryService
{
    /**
     * Reserve one copy for every PENDING item of the request. Call it right after the items are created.
     *
     * @throws BusinessException 409 when a book has no free copy (or was deleted): nothing is reserved.
     */
    public function reserve(BorrowingRequest $request, ?User $actor = null): void
    {
        DB::transaction(function () use ($request, $actor): void {
            $items = $this->lockPendingItems($request);
            $books = $this->lockBooks($items);

            foreach ($items as $item) {
                $book = $books->get($item->book_id);

                if ($book === null || $book->trashed() || $book->available_quantity < 1) {
                    throw BusinessException::conflict(
                        __('messages.book_unavailable', ['title' => $book?->title ?? '#'.$item->book_id])
                    );
                }

                $book->increment('reserved_quantity');
                $this->record($book, $item, InventoryMovementType::Reserve, -1, $actor);
            }
        });

        $request->unsetRelation('items');
    }

    /**
     * Give back the reserved copies of the request's PENDING items and cancel those items.
     * Use it when the request is rejected or cancelled before it was sent.
     *
     * @throws BusinessException 409 when there is nothing to release (already sent / released).
     */
    public function release(BorrowingRequest $request, ?User $actor = null): void
    {
        DB::transaction(function () use ($request, $actor): void {
            $items = $this->lockPendingItems($request);
            $books = $this->lockBooks($items);

            foreach ($items as $item) {
                $book = $books->get($item->book_id);
                $this->assertAbove0($book->reserved_quantity, 'reserved_quantity', $book);

                $book->decrement('reserved_quantity');
                $item->item_status = ItemStatus::Cancelled;
                $item->save();

                $this->record($book, $item, InventoryMovementType::Release, 1, $actor);
            }
        });

        $request->unsetRelation('items');
    }

    /**
     * Move the request's PENDING items from "reserved" to "borrowed" (the copies leave the library).
     * This is the stock change the project brief asks for when the status becomes "sent".
     *
     * @throws BusinessException 409 when there is nothing to ship (already shipped / released).
     */
    public function ship(BorrowingRequest $request, ?User $actor = null): void
    {
        DB::transaction(function () use ($request, $actor): void {
            $items = $this->lockPendingItems($request);
            $books = $this->lockBooks($items);

            foreach ($items as $item) {
                $book = $books->get($item->book_id);
                $this->assertAbove0($book->reserved_quantity, 'reserved_quantity', $book);

                $book->decrement('reserved_quantity');
                $book->increment('borrowed_quantity');
                $item->item_status = ItemStatus::Borrowed;
                $item->save();

                $this->record($book, $item, InventoryMovementType::Ship, 0, $actor);
            }
        });

        $request->unsetRelation('items');
    }

    /**
     * The owner got ONE book back: the copy is available again and the item is marked as returned today.
     *
     * @return bool true when this was the last open item of the request (the caller can close the request)
     *
     * @throws BusinessException 409 when the item is not currently borrowed.
     */
    public function confirmReturn(BorrowingRequestItem $item, ?User $actor = null): bool
    {
        $requestIsComplete = DB::transaction(function () use ($item, $actor): bool {
            $locked = BorrowingRequestItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->item_status, [ItemStatus::Borrowed, ItemStatus::ReturnRequested], true)) {
                throw BusinessException::conflict(__('messages.request_state_conflict'));
            }

            $book = Book::withTrashed()->whereKey($locked->book_id)->lockForUpdate()->firstOrFail();
            $this->assertAbove0($book->borrowed_quantity, 'borrowed_quantity', $book);

            $book->decrement('borrowed_quantity');
            $locked->item_status = ItemStatus::Returned;
            $locked->actual_return_date = today();
            $locked->save();

            $this->record($book, $locked, InventoryMovementType::Returned, 1, $actor);

            return ! BorrowingRequestItem::query()
                ->where('borrowing_request_id', $locked->borrowing_request_id)
                ->whereIn('item_status', [ItemStatus::Pending->value, ItemStatus::Borrowed->value, ItemStatus::ReturnRequested->value])
                ->exists();
        });

        $item->refresh();

        return $requestIsComplete;
    }

    /**
     * Owner changes the total number of copies of a book (adds new copies, removes lost ones...).
     *
     * @throws BusinessException 422 when the new total is below what is reserved + borrowed.
     */
    public function adjustTotal(Book $book, int $newTotal, ?User $actor = null, ?string $notes = null): Book
    {
        return DB::transaction(function () use ($book, $newTotal, $actor, $notes): Book {
            $locked = Book::withTrashed()->whereKey($book->id)->lockForUpdate()->firstOrFail();

            $minimum = $locked->reserved_quantity + $locked->borrowed_quantity;

            if ($newTotal < $minimum) {
                $message = __('messages.inventory_total_below_minimum', ['minimum' => $minimum]);

                throw BusinessException::unprocessable($message, ['total_quantity' => [$message]]);
            }

            $change = $newTotal - $locked->total_quantity;

            if ($change !== 0) {
                $locked->total_quantity = $newTotal;
                $locked->save();

                InventoryMovement::create([
                    'book_id' => $locked->id,
                    'actor_user_id' => $actor?->id,
                    'movement_type' => InventoryMovementType::ManualAdjustment,
                    'quantity_change' => $change,
                    'notes' => $notes,
                ]);
            }

            return $locked;
        });
    }

    // ------------------------------------------------------------------ internals

    /** The request's pending items, locked, in book order. */
    private function lockPendingItems(BorrowingRequest $request): Collection
    {
        $items = BorrowingRequestItem::query()
            ->where('borrowing_request_id', $request->id)
            ->where('item_status', ItemStatus::Pending->value)
            ->orderBy('book_id')
            ->lockForUpdate()
            ->get();

        if ($items->isEmpty()) {
            throw BusinessException::conflict(__('messages.request_state_conflict'));
        }

        return $items;
    }

    /**
     * The books of those items, locked in ascending id order and keyed by id.
     * Soft-deleted books are included: a request that already holds copies must still be able to finish.
     */
    private function lockBooks(Collection $items): Collection
    {
        return Book::withTrashed()
            ->whereIn('id', $items->pluck('book_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }

    private function record(Book $book, BorrowingRequestItem $item, InventoryMovementType $type, int $change, ?User $actor): void
    {
        InventoryMovement::create([
            'book_id' => $book->id,
            'borrowing_request_id' => $item->borrowing_request_id,
            'borrowing_request_item_id' => $item->id,
            'actor_user_id' => $actor?->id,
            'movement_type' => $type,
            'quantity_change' => $change,
        ]);
    }

    /** A counter that is already 0 can never be decreased: the stock is corrupted, this is a bug, not a user error. */
    private function assertAbove0(int $value, string $counter, Book $book): void
    {
        if ($value < 1) {
            throw new LogicException("Inventory is out of sync: {$counter} of book #{$book->id} is already 0.");
        }
    }
}
