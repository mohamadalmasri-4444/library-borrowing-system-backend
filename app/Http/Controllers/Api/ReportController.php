<?php

namespace App\Http\Controllers\Api;

use App\Enums\BorrowingRequestStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\BorrowingRequest;
use App\Models\BorrowingRequestItem;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    // 1. تقرير صاحب المكتبة: وضع الطلبات وعدد الكتب المستعارة خلال مدة معينة
    public function ownerReport(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['required', 'date'],
            'to'   => ['required', 'date', 'after_or_equal:from'],
        ]);

        $from = $validated['from'] . ' 00:00:00';
        $to   = $validated['to'] . ' 23:59:59';

        $requestsQuery = BorrowingRequest::whereBetween('created_at', [$from, $to]);

        $totalBorrowedBooks = BorrowingRequestItem::whereHas('borrowingRequest', function ($q) use ($from, $to) {
            $q->whereBetween('created_at', [$from, $to])
              ->whereIn('status', [BorrowingRequestStatus::Sent, BorrowingRequestStatus::Received]);
        })->count();

        $totalRevenue = Payment::where('payment_status', PaymentStatus::Paid)
            ->whereBetween('confirmed_at', [$from, $to])
            ->sum('amount');

        return response()->json([
            'message' => 'تم جلب تقرير صاحب المكتبة بنجاح.',
            'period'  => [
                'from' => $validated['from'],
                'to'   => $validated['to'],
            ],
            'data'    => [
                'total_requests'       => (clone $requestsQuery)->count(),
                'pending_requests'     => (clone $requestsQuery)->where('status', BorrowingRequestStatus::Pending)->count(),
                'preparing_requests'   => (clone $requestsQuery)->where('status', BorrowingRequestStatus::Preparing)->count(),
                'sent_requests'        => (clone $requestsQuery)->where('status', BorrowingRequestStatus::Sent)->count(),
                'received_requests'    => (clone $requestsQuery)->where('status', BorrowingRequestStatus::Received)->count(),
                'total_borrowed_books' => $totalBorrowedBooks,
                'total_revenue'        => number_format((float) $totalRevenue, 2, '.', ''),
            ],
        ]);
    }

    // 2. تقرير المستعير: عمليات الاستعارة الخاصة به خلال فترة معينة
    public function borrowerReport(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['required', 'date'],
            'to'   => ['required', 'date', 'after_or_equal:from'],
        ]);

        $from   = $validated['from'] . ' 00:00:00';
        $to     = $validated['to'] . ' 23:59:59';
        $userId = $request->user()->id;

        $requests = BorrowingRequest::where('user_id', $userId)
            ->whereBetween('created_at', [$from, $to])
            ->with(['items.book:id,title,author', 'payment:id,borrowing_request_id,amount,payment_status'])
            ->latest()
            ->get();

        $totalBooksCount = $requests->sum(fn ($req) => $req->items->count());
        $totalSpent      = $requests->sum(fn ($req) => ($req->payment && $req->payment->payment_status === PaymentStatus::Paid) ? $req->payment->amount : 0);

        return response()->json([
            'message' => 'تم جلب تقرير المستعير بنجاح.',
            'period'  => [
                'from' => $validated['from'],
                'to'   => $validated['to'],
            ],
            'data'    => [
                'total_requests'       => $requests->count(),
                'total_borrowed_books' => $totalBooksCount,
                'total_amount_spent'   => number_format((float) $totalSpent, 2, '.', ''),
                'requests_history'     => $requests,
            ],
        ]);
    }
}
