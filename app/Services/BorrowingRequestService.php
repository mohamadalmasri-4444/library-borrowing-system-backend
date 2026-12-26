<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\BorrowingRequestStatus;
use App\Exceptions\BusinessException;
use App\Models\Book;
use App\Models\BorrowingRequest;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Read and create borrowing requests (the borrower's side).
 * The owner's workflow (approve / reject / ship / receive / returns / payment) is written by the other
 * developer on top of InventoryService and NotificationService.
 */
final class BorrowingRequestService
{
    public const DEFAULT_PER_PAGE = 15;

    public function __construct(
        private readonly InventoryService $inventory,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Creates, in ONE transaction: the request, one item per book (with the price of TODAY),
     * the payment record (unpaid), the reservation of the copies and the notification to the owner.
     * If any book has no free copy nothing at all is saved (BusinessException 409).
     *
     * @param  array{delivery_address: string, location_details?: string|null, payment_method: string, payment_note?: string|null, items: array<int, array{book_id: int, expected_return_date: string}>}  $data
     */
    public function create(User $borrower, array $data): BorrowingRequest
    {
        return DB::transaction(function () use ($borrower, $data): BorrowingRequest {
            $books = Book::query()
                ->whereIn('id', collect($data['items'])->pluck('book_id'))
                ->get()
                ->keyBy('id');

            $request = BorrowingRequest::create([
                'user_id' => $borrower->id,
                'delivery_address' => $data['delivery_address'],
                'location_details' => $data['location_details'] ?? null,
            ]);

            $total = 0.0;

            foreach ($data['items'] as $line) {
                $book = $books->get((int) $line['book_id']);

                // Deleted between the validation and now.
                if ($book === null) {
                    throw BusinessException::conflict(__('messages.book_unavailable', ['title' => '#'.$line['book_id']]));
                }

                $request->items()->create([
                    'book_id' => $book->id,
                    'price_at_request' => $book->rental_price,
                    'expected_return_date' => $line['expected_return_date'],
                ]);

                $total += (float) $book->rental_price;
            }

            Payment::create([
                'borrowing_request_id' => $request->id,
                'amount' => round($total, 2),
                'payment_method' => $data['payment_method'],
                'payment_note' => $data['payment_note'] ?? null,
            ]);

            // Holds one copy of every book (409 + full rollback if one is not available).
            $this->inventory->reserve($request, $borrower);

            $this->notifications->newRequest($request);

            // A fresh copy with exactly the relations a borrower gets everywhere else
            // (the notification code loaded the "user" relation on $request, the borrower must not receive it).
            return BorrowingRequest::query()
                ->with($this->relationsFor($borrower))
                ->findOrFail($request->id);
        });
    }

    /**
     * A borrower gets his own requests, the owner gets everybody's.
     *
     * @param  array{status?: string|null, scope?: string|null, from?: string|null, to?: string|null, user_id?: int|null, per_page?: int|null}  $filters
     */
    public function paginate(User $user, array $filters): LengthAwarePaginator
    {
        $query = BorrowingRequest::query()
            ->visibleTo($user)
            ->with($this->relationsFor($user));

        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }

        $this->applyScope($query, $filters['scope'] ?? null);

        if (filled($filters['from'] ?? null)) {
            $query->whereDate('created_at', '>=', $filters['from']);
        }

        if (filled($filters['to'] ?? null)) {
            $query->whereDate('created_at', '<=', $filters['to']);
        }

        // Only the owner can look at one borrower's requests; for a borrower the filter is ignored
        // (visibleTo() already restricts him to his own).
        if ($user->isOwner() && filled($filters['user_id'] ?? null)) {
            $query->where('user_id', (int) $filters['user_id']);
        }

        return $query
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? self::DEFAULT_PER_PAGE));
    }

    /** One request, only if this user is allowed to see it (otherwise null, as if it did not exist). */
    public function find(User $user, int $id): ?BorrowingRequest
    {
        return BorrowingRequest::query()
            ->visibleTo($user)
            ->with($this->relationsFor($user))
            ->find($id);
    }

    // ------------------------------------------------------------------ internals

    private function applyScope(Builder $query, ?string $scope): void
    {
        match ($scope) {
            'active' => $query->whereIn('status', BorrowingRequestStatus::activeValues()),
            'archive' => $query->whereIn('status', BorrowingRequestStatus::archiveValues()),
            default => null,
        };
    }

    /** @return list<string> */
    private function relationsFor(User $user): array
    {
        $relations = ['items.book', 'payment'];

        if ($user->isOwner()) {
            $relations[] = 'user';
        }

        return $relations;
    }
}
