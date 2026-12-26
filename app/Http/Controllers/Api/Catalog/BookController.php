<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListBooksRequest;
use App\Http\Resources\BookResource;
use App\Models\Book;
use App\Services\BookCatalogService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class BookController extends Controller
{
    public function __construct(private readonly BookCatalogService $catalog) {}

    /**
     * GET /api/books?search=&category_id=&author=&available=&sort=&page=&per_page=
     */
    public function index(ListBooksRequest $request): JsonResponse
    {
        $books = $this->catalog->search($request->validated(), $request->user());

        return ApiResponse::paginated($books, BookResource::class);
    }

    /**
     * GET /api/books/{book}
     * A soft-deleted or unknown book gives 404 (route model binding).
     */
    public function show(Request $request, Book $book): JsonResponse
    {
        return ApiResponse::success(
            new BookResource($this->catalog->details($book, $request->user()))
        );
    }

    /**
     * POST /api/books
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_id'    => ['required', 'integer', 'exists:categories,id'],
            'title'          => ['required', 'string', 'max:255'],
            'author'         => ['required', 'string', 'max:255'],
            'description'    => ['nullable', 'string'],
            'rental_price'   => ['required', 'numeric', 'min:0'],
            'total_quantity' => ['required', 'integer', 'min:1'],
        ]);

        $book = Book::create($validated);

        return ApiResponse::created(
            new BookResource($book->load('category')),
            'تمت إضافة الكتاب بنجاح.'
        );
    }
}
