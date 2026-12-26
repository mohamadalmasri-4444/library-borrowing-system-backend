<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Borrower;

use App\Http\Controllers\Controller;
use App\Http\Requests\AddFavoriteRequest;
use App\Http\Requests\ListFavoritesRequest;
use App\Http\Resources\BookResource;
use App\Services\FavoriteService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class FavoriteController extends Controller
{
    public function __construct(private readonly FavoriteService $favorites) {}

    /** GET /api/favorites?page=&per_page= */
    public function index(ListFavoritesRequest $request): JsonResponse
    {
        $books = $this->favorites->list(
            $request->user(),
            (int) $request->validated('per_page', FavoriteService::DEFAULT_PER_PAGE),
        );

        return ApiResponse::paginated($books, BookResource::class);
    }

    /** POST /api/favorites  { "book_id": 5 } */
    public function store(AddFavoriteRequest $request): JsonResponse
    {
        $added = $this->favorites->add($request->user(), (int) $request->validated('book_id'));

        return $added
            ? ApiResponse::message(__('messages.favorite_added'), 201)
            : ApiResponse::message(__('messages.favorite_exists'));
    }

    /** DELETE /api/favorites/{book} */
    public function destroy(Request $request, int $book): JsonResponse
    {
        if (! $this->favorites->remove($request->user(), $book)) {
            return ApiResponse::error(__('messages.favorite_not_found'), 404);
        }

        return ApiResponse::message(__('messages.favorite_removed'));
    }
}
