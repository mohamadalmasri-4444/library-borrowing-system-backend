<?php

namespace App\Http\Controllers\Api;

use App\Enums\BorrowingRequestStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PaymentController extends Controller
{
    // 1. شحن رصيد زبون من قبل مدير المكتبة (محفظة إلكترونية)
    public function topUp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'amount'  => ['required', 'numeric', 'min:1'],
        ]);

        $customer = User::findOrFail($validated['user_id']);

        if ($customer->role !== UserRole::Borrower) {
            return response()->json([
                'message' => 'يمكن شحن الرصيد لحسابات المستعيرين فقط.'
            ], 422);
        }

        $customer->balance += $validated['amount'];
        $customer->save();

        return response()->json([
            'message' => 'تم شحن رصيد الزبون بنجاح.',
            'data'    => [
                'user_id'     => $customer->id,
                'name'        => $customer->name,
                'new_balance' => $customer->balance,
            ],
        ]);
    }

    // 2. دفع الزبون للطلب عبر محفظته الإلكترونية (خصم من الزبون + إضافة للمدير + موافقة تلقائية)
    public function payWithWallet(Request $request, int $id): JsonResponse
    {
        $payment = Payment::with('borrowingRequest.user')->findOrFail($id);
        $customer = $request->user();

        if ($payment->borrowingRequest->user_id !== $customer->id) {
            return response()->json(['message' => 'غير مصرح لك بدفع هذا الطلب.'], 403);
        }

        if ($payment->payment_status === PaymentStatus::Paid) {
            return response()->json(['message' => 'تم دفع هذا الطلب مسبقاً.'], 422);
        }

        if ($customer->balance < $payment->amount) {
            return response()->json([
                'message' => 'رصيد المحفظة غير كافٍ. يرجى شحن الرصيد من مدير المكتبة.',
                'current_balance' => $customer->balance,
                'required_amount' => $payment->amount,
            ], 422);
        }

        $owner = User::where('role', UserRole::Owner)->first();

        DB::transaction(function () use ($payment, $customer, $owner) {
            // خصم من الزبون
            $customer->balance -= $payment->amount;
            $customer->save();

            // إضافة لرصيد مدير المكتبة
            if ($owner) {
                $owner->balance += $payment->amount;
                $owner->save();
            }

            // تحديث حالة الدفع إلى مدفوع
            $payment->payment_method = PaymentMethod::Wallet;
            $payment->payment_status = PaymentStatus::Paid;
            $payment->reported_at = now();
            $payment->confirmed_at = now();
            $payment->save();

            // موافقة تلقائية من الخادم وتحويل الطلب إلى "قيد التحضير"
            $borrowingRequest = $payment->borrowingRequest;
            if ($borrowingRequest->status === BorrowingRequestStatus::Pending) {
                $borrowingRequest->status = BorrowingRequestStatus::Preparing;
                $borrowingRequest->approved_at = now();
                $borrowingRequest->save();
            }
        });

        return response()->json([
            'message' => 'تم الدفع من المحفظة والموافقة التلقائية على الطلب بنجاح.',
            'data'    => [
                'payment'     => $payment->fresh('borrowingRequest'),
                'new_balance' => $customer->fresh()->balance,
            ],
        ]);
    }

    // 3. تأكيد استلام الدفع من قبل المدير
    public function confirm(int $id): JsonResponse
    {
        $payment = Payment::with('borrowingRequest.user')->findOrFail($id);

        if ($payment->payment_status === PaymentStatus::Paid) {
            return response()->json([
                'message' => 'تم تأكيد هذه الدفعة مسبقاً.'
            ], 422);
        }

        // إذا كانت طريقة الدفع بالمحفظة، ننفذ التحويل المالي عند التأكيد
        if ($payment->payment_method === PaymentMethod::Wallet) {
            $customer = $payment->borrowingRequest->user;
            $owner = User::where('role', UserRole::Owner)->first();

            if ($customer->balance < $payment->amount) {
                return response()->json([
                    'message' => 'رصيد الزبون غير كافٍ لإتمام عملية الدفع.'
                ], 422);
            }

            DB::transaction(function () use ($payment, $customer, $owner) {
                $customer->balance -= $payment->amount;
                $customer->save();

                if ($owner) {
                    $owner->balance += $payment->amount;
                    $owner->save();
                }

                $payment->payment_status = PaymentStatus::Paid;
                $payment->confirmed_at = now();
                $payment->save();
            });
        } else {
            $payment->payment_status = PaymentStatus::Paid;
            $payment->confirmed_at = now();
            $payment->save();
        }

        return response()->json([
            'message' => 'تم تأكيد الدفع وتحويل الحالة إلى مدفوع بنجاح.',
            'data'    => $payment->fresh('borrowingRequest'),
        ]);
    }

    public function myWallet(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'message' => 'تم جلب بيانات المحفظة بنجاح.',
            'data'    => [
                'user_id' => $user->id,
                'name'    => $user->name,
                'role'    => $user->role,
                'balance' => $user->balance,
            ],
        ]);
    }

    // 4. تغيير حالة الدفع بين مدفوع (paid) وغير مدفوع (unpaid)
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'payment_status' => ['required', Rule::enum(PaymentStatus::class)],
        ]);

        $payment = Payment::with('borrowingRequest.user')->findOrFail($id);
        $newStatus = PaymentStatus::from($validated['payment_status']);

        if ($payment->payment_status === $newStatus) {
            return response()->json(['message' => 'حالة الدفع هي نفسها بالفعل.'], 422);
        }

        DB::transaction(function () use ($payment, $newStatus) {
            if ($payment->payment_method === PaymentMethod::Wallet && $newStatus === PaymentStatus::Unpaid) {
                $customer = $payment->borrowingRequest->user;
                $owner = User::where('role', UserRole::Owner)->first();

                $customer->balance += $payment->amount;
                $customer->save();

                if ($owner && $owner->balance >= $payment->amount) {
                    $owner->balance -= $payment->amount;
                    $owner->save();
                }
            }

            $payment->payment_status = $newStatus;
            $payment->confirmed_at = ($newStatus === PaymentStatus::Paid) ? now() : null;
            $payment->save();
        });

        return response()->json([
            'message' => 'تم تحديث حالة الدفع بنجاح.',
            'data'    => $payment->fresh('borrowingRequest'),
        ]);
    }
}
