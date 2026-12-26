<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Book;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Read side of the catalog: searching, filtering, sorting and the book details.
 * Used by both roles (the borrower app and the owner dashboard).
 */
final class BookCatalogService
{
    public const DEFAULT_PER_PAGE = 15;

    /**
     * @param  array{search?: string|null, category_id?: int|null, author?: string|null, available?: bool|null, sort?: string|null, per_page?: int|null}  $filters
     */
    public function search(array $filters, User $user): LengthAwarePaginator
    {
        $query = Book::query()
            ->with('category')
            ->withExists($this->favoriteFlag($user));

        if (filled($filters['search'] ?? null)) {
            $like = $this->like($filters['search']);

            // "Search by book name or category" (project brief) + author.
            $query->where(function (Builder $q) use ($like): void {
                $q->whereRaw("books.title LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("books.author LIKE ? ESCAPE '!'", [$like])
                    ->orWhereHas('category', function (Builder $category) use ($like): void {
                        $category->whereRaw("categories.name LIKE ? ESCAPE '!'", [$like]);
                    });
            });
        }

        if (filled($filters['category_id'] ?? null)) {
            $query->where('books.category_id', (int) $filters['category_id']);
        }

        if (filled($filters['author'] ?? null)) {
            $query->whereRaw("books.author LIKE ? ESCAPE '!'", [$this->like($filters['author'])]);
        }

        if (! empty($filters['available'])) {
            $query->whereRaw('books.total_quantity > books.reserved_quantity + books.borrowed_quantity');
        }

        match ($filters['sort'] ?? 'newest') {
            'title' => $query->orderBy('books.title'),
            'price_asc' => $query->orderBy('books.rental_price')->orderBy('books.title'),
            'price_desc' => $query->orderByDesc('books.rental_price')->orderBy('books.title'),
            default => $query->orderByDesc('books.created_at')->orderByDesc('books.id'),
        };

        return $query->paginate((int) ($filters['per_page'] ?? self::DEFAULT_PER_PAGE));
    }

    /** Adds the category and the "is this book in MY favorites" flag to an already found book. */
    public function details(Book $book, User $user): Book
    {
        return $book->load('category')->loadExists($this->favoriteFlag($user));
    }

    /**
     * @return array<string, \Closure>
     */
    private function favoriteFlag(User $user): array
    {
        return [
            'favoritedBy as is_favorite' => fn (Builder $query) => $query->where('users.id', $user->id),
        ];
    }

    /** "%term%" with LIKE wildcards inside the term escaped (escape character: "!"). */
    private function like(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($term)).'%';
    }
}
