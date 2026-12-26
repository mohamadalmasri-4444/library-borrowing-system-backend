<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Book;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;

final class FavoriteService
{
    public const DEFAULT_PER_PAGE = 15;

    /** The user's favorite books, the most recently added first. Deleted books are hidden. */
    public function list(User $user, int $perPage = self::DEFAULT_PER_PAGE): LengthAwarePaginator
    {
        $books = $user->favoriteBooks()
            ->with('category')
            ->orderByDesc('favorites.created_at')
            ->orderByDesc('favorites.id')
            ->paginate($perPage);

        // Everything in this list is a favorite by definition (same flag the catalog uses).
        $books->getCollection()->each(fn (Book $book) => $book->setAttribute('is_favorite', true));

        return $books;
    }

    /**
     * Adding twice is harmless (the unique key user+book protects it).
     *
     * @return bool true when the book was added now, false when it was already a favorite
     */
    public function add(User $user, int $bookId): bool
    {
        try {
            return $user->favorites()->firstOrCreate(['book_id' => $bookId])->wasRecentlyCreated;
        } catch (UniqueConstraintViolationException) {
            // Two taps at the same moment: the other request won the race.
            return false;
        }
    }

    /** @return bool false when the book was not in the user's favorites */
    public function remove(User $user, int $bookId): bool
    {
        return $user->favorites()->where('book_id', $bookId)->delete() > 0;
    }
}
