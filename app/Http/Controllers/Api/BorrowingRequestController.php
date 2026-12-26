<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\BorrowingRequestStatus;
use App\Enums\InventoryMovementType;
use App\Http\Controllers\Controller;
use App\Http\Requests\ListBorrowingRequestsRequest;
use App\Http\Requests\StoreBorrowingRequestRequest;
use App\Http\Resources\BorrowingRequestResource;
use App\Models\Book;
use App\Models\BorrowingRequest;
use App\Models\InventoryMovement;
use App\Services\BorrowingRequestService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class BorrowingRequestController extends Controller
{
    public function __construct(private readonly BorrowingRequestService $requests) {}

    /**
     * GET /api/borrowing-requests?status=&scope=active|archive&from=&to=&page=&per_page=
     * Borrower: his own requests. Owner: everybody's (plus ?user_id=).
     */
    public function index(ListBorrowingRequestsRequest $request): JsonResponse
    {
        return ApiResponse::paginated(
            $this->requests->paginate($request->user(), $request->validated()),
            BorrowingRequestResource::class,
        );
    }

    /** GET /api/borrowing-requests/{id}  (somebody else's request answers 404, as if it did not exist) */
    public function show(Request $request, int $id): JsonResponse
    {
        $found = $this->requests->find($request->user(), $id);

        if ($found === null) {
            return ApiResponse::error(__('messages.borrowing_request_not_found'), 404);
        }

        return ApiResponse::success(new BorrowingRequestResource($found));
    }

    /** POST /api/borrowing-requests  (borrower only) */
    public function store(StoreBorrowingRequestRequest $request): JsonResponse
    {
        $created = $this->requests->create($request->user(), $request->validated());

        return ApiResponse::created(new BorrowingRequestResource($created), __('messages.borrowing_request_created'));
    }

    /** PATCH /api/borrowing-requests/{id}/approve */
    public function approve(int $id): JsonResponse
    {
        $borrowingRequest = BorrowingRequest::findOrFail($id);

        if ($borrowingRequest->status !== BorrowingRequestStatus::Pending) {
            return ApiResponse::error('لا يمكن الموافقة إلا على الطلبات قيد الانتظار.', 422);
        }

        $borrowingRequest->status = BorrowingRequestStatus::Preparing;
        $borrowingRequest->approved_at = now();
        $borrowingRequest->save();

        return ApiResponse::success(
            new BorrowingRequestResource($borrowingRequest->load(['items.book', 'payment'])),
            'تمت الموافقة على الطلب وتحويله إلى قيد التحضير.'
        );
    }

    /** PATCH /api/borrowing-requests/{id}/ship */
    public function ship(Request $request, int $id): JsonResponse
    {
        $borrowingRequest = BorrowingRequest::with('items')->findOrFail($id);

        if ($borrowingRequest->status !== BorrowingRequestStatus::Preparing) {
            return ApiResponse::error('يجب أن يكون الطلب قيد التحضير قبل إرساله.', 422);
        }

        DB::transaction(function () use ($borrowingRequest, $request): void {
            foreach ($borrowingRequest->items as $item) {
                $book = Book::lockForUpdate()->findOrFail($item->book_id);

                if ($book->reserved_quantity > 0) {
                    $book->reserved_quantity -= 1;
                }

                // تحديث حالة الكتاب داخل الطلب إلى "مستعار"
                $item->item_status = \App\Enums\ItemStatus::Borrowed;
                $item->save();

                $book->borrowed_quantity += 1;
                $book->save();

                InventoryMovement::create([
                    'book_id'                   => $book->id,
                    'borrowing_request_id'      => $borrowingRequest->id,
                    'borrowing_request_item_id' => $item->id,
                    'actor_user_id'             => $request->user()->id,
                    'movement_type'             => InventoryMovementType::Ship,
                    'quantity_change'           => -1,
                    'notes'                     => 'تم إرسال الكتاب للمستعير',
                ]);
            }

            $borrowingRequest->status = BorrowingRequestStatus::Sent;
            $borrowingRequest->sent_at = now();
            $borrowingRequest->save();
        });

        return ApiResponse::success(
            new BorrowingRequestResource($borrowingRequest->fresh(['items.book', 'payment'])),
            'تم إرسال الطلب وتحديث الكمية بالمخزون بنجاح.'
        );
    }

    /** PATCH /api/borrowing-requests/{id}/receive */
    public function receive(Request $request, int $id): JsonResponse
    {
        $borrowingRequest = BorrowingRequest::visibleTo($request->user())->findOrFail($id);

        if ($borrowingRequest->status !== BorrowingRequestStatus::Sent) {
            return ApiResponse::error('لا يمكن تأكيد الاستلام إلا للطلبات التي تم إرسالها.', 422);
        }

        $borrowingRequest->status = BorrowingRequestStatus::Received;
        $borrowingRequest->received_at = now();
        $borrowingRequest->save();

        return ApiResponse::success(
            new BorrowingRequestResource($borrowingRequest->load(['items.book', 'payment'])),
            'تم تأكيد استلام الطلب بنجاح.'
        );
    }
}
