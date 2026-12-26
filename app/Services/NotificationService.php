<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\BorrowingRequestStatus;
use App\Enums\NotificationType;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\AppNotification;
use App\Models\BorrowingRequest;
use App\Models\BorrowingRequestItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Creates the in-app notifications (the notifications table).
 *
 * Every notification is written in the RECIPIENT's preferred language (lang/{ar,en}/notifications.php),
 * no matter which language the person who triggered it uses. It is stored as final text.
 *
 * The methods are named after the business event, so the callers never build titles, texts
 * or types by hand. To add a new kind of notification: add a case to NotificationType,
 * the texts to both lang files and one method here.
 *
 * Nothing here opens a transaction: the notification is saved with whatever transaction the caller runs in
 * (if the caller rolls back, the notification disappears with it).
 */
final class NotificationService
{
    /** A borrower sent a new request  ->  every owner. */
    public function newRequest(BorrowingRequest $request): void
    {
        $request->loadMissing(['user', 'items.book']);

        User::query()
            ->where('role', UserRole::Owner->value)
            ->get()
            ->each(fn (User $owner) => $this->send(
                $owner, NotificationType::NewRequest, 'new_request', $this->requestParams($request, $owner), $request,
            ));
    }

    /**
     * The status of a request changed  ->  its borrower.
     * Call it AFTER saving the new status: the text is chosen from $request->status.
     * (pending sends nothing: the borrower created it himself.)
     */
    public function requestStatusChanged(BorrowingRequest $request): void
    {
        $variant = match ($request->status) {
            BorrowingRequestStatus::Preparing => 'preparing',
            BorrowingRequestStatus::Sent => 'sent',
            BorrowingRequestStatus::Received => 'received',
            BorrowingRequestStatus::Returned => 'returned',
            BorrowingRequestStatus::Rejected => 'rejected',
            BorrowingRequestStatus::Cancelled => 'cancelled',
            BorrowingRequestStatus::Pending => null,
        };

        if ($variant === null) {
            return;
        }

        $request->loadMissing(['user', 'items.book']);

        $this->send(
            $request->user, NotificationType::StatusUpdate, "status_update.{$variant}",
            $this->requestParams($request, $request->user), $request,
        );
    }

    /** The owner changed the payment status (paid / unpaid)  ->  the borrower. */
    public function paymentUpdated(BorrowingRequest $request): void
    {
        $request->loadMissing(['user', 'items.book', 'payment']);

        $payment = $request->payment;

        if ($payment === null) {
            return;
        }

        $variant = $payment->payment_status === PaymentStatus::Paid ? 'paid' : 'unpaid';

        $this->send(
            $request->user, NotificationType::PaymentUpdated, "payment_updated.{$variant}",
            $this->requestParams($request, $request->user) + ['amount' => number_format((float) $payment->amount, 2, '.', '')],
            $request,
        );
    }

    /** The owner confirmed that ONE book came back  ->  the borrower. */
    public function returnConfirmed(BorrowingRequestItem $item): void
    {
        $item->loadMissing(['borrowingRequest.user', 'book']);

        $request = $item->borrowingRequest;

        $this->send(
            $request->user, NotificationType::ReturnConfirmed, 'return_confirmed',
            ['number' => $request->id, 'book' => $item->book->title], $request,
        );
    }

    /**
     * Reminder about the return date  ->  the borrower. Used by the scheduled command.
     *
     * $items = the borrowed items of this request that are due soon or late (one reminder lists them all).
     * The wording follows the EARLIEST due date: "N days left", "due today" or "N days late".
     * At most ONE reminder per request per day: calling it again the same day does nothing.
     *
     * @param  Collection<int, BorrowingRequestItem>  $items
     * @return bool true when a reminder was created, false when there was nothing to send or it was already sent today
     */
    public function returnReminder(BorrowingRequest $request, Collection $items): bool
    {
        if ($items->isEmpty()) {
            return false;
        }

        $alreadySent = AppNotification::query()
            ->where('user_id', $request->user_id)
            ->where('borrowing_request_id', $request->id)
            ->where('type', NotificationType::ReturnReminder->value)
            ->whereDate('created_at', today())
            ->exists();

        if ($alreadySent) {
            return false;
        }

        $request->loadMissing('user');
        $items->loadMissing('book');

        $locale = $request->user->preferred_language->value;
        // Signed number of days from today to the EARLIEST due date: > 0 upcoming, 0 today, < 0 late.
        $earliest = $items->sortBy(fn (BorrowingRequestItem $item) => $item->expected_return_date)->first()->expected_return_date;
        $daysLeft = (int) round(today()->diffInDays($earliest->copy()->startOfDay(), false));

        $variant = match (true) {
            $daysLeft > 0 => 'upcoming',
            $daysLeft === 0 => 'today',
            default => 'overdue',
        };

        $books = $items
            ->map(fn (BorrowingRequestItem $item) => $item->book->title.' ('.$item->expected_return_date->format('Y-m-d').')')
            ->implode($this->separator($locale));

        $this->send(
            $request->user, NotificationType::ReturnReminder, "return_reminder.{$variant}",
            [
                'number' => $request->id,
                'days' => trans_choice('notifications.days', abs($daysLeft), [], $locale),
                'books' => $books,
            ],
            $request,
        );

        return true;
    }

    // ------------------------------------------------------------------ internals

    /** @param array<string, mixed> $params */
    private function send(User $to, NotificationType $type, string $key, array $params, ?BorrowingRequest $request): AppNotification
    {
        $locale = $to->preferred_language->value;

        return AppNotification::create([
            'user_id' => $to->id,
            'borrowing_request_id' => $request?->id,
            'title' => __("notifications.{$key}.title", $params, $locale),
            'body' => __("notifications.{$key}.body", $params, $locale),
            'type' => $type->value,
        ]);
    }

    /** @return array{number: int, customer: string, books: string} */
    private function requestParams(BorrowingRequest $request, User $recipient): array
    {
        return [
            'number' => $request->id,
            'customer' => $request->user->name,
            'books' => $request->items
                ->map(fn (BorrowingRequestItem $item) => $item->book->title)
                ->implode($this->separator($recipient->preferred_language->value)),
        ];
    }

    private function separator(string $locale): string
    {
        return $locale === 'ar' ? '، ' : ', ';
    }
}
