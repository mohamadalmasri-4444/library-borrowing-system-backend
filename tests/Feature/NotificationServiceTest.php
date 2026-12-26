<?php

namespace Tests\Feature;

use App\Enums\BorrowingRequestStatus;
use App\Enums\ItemStatus;
use App\Models\AppNotification;
use App\Models\Book;
use App\Models\BorrowingRequest;
use App\Models\BorrowingRequestItem;
use App\Models\Payment;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationServiceTest extends TestCase
{
    use RefreshDatabase;

    private NotificationService $notifications;

    protected function setUp(): void
    {
        parent::setUp();

        $this->notifications = app(NotificationService::class);
    }

    /** @return array{0: BorrowingRequest, 1: BorrowingRequestItem} */
    private function requestOf(User $borrower, string $title = 'Clean Code', ?string $dueOn = null, ItemStatus $status = ItemStatus::Pending): array
    {
        $request = BorrowingRequest::factory()->for($borrower, 'user')->create();
        $item = BorrowingRequestItem::factory()
            ->for($request, 'borrowingRequest')
            ->for(Book::factory()->create(['title' => $title]))
            ->status($status)
            ->dueOn($dueOn ?? now()->addDays(7)->toDateString())
            ->create();

        return [$request, $item];
    }

    // ------------------------------------------------------------------ new request

    public function test_a_new_request_notifies_every_owner_in_his_own_language(): void
    {
        $ownerAr = User::factory()->owner()->create();
        $ownerEn = User::factory()->owner()->english()->create();
        $borrower = User::factory()->create(['name' => 'Sara']);
        [$request] = $this->requestOf($borrower);

        $this->notifications->newRequest($request);

        $this->assertDatabaseCount('notifications', 2);

        $ar = AppNotification::where('user_id', $ownerAr->id)->firstOrFail();
        $this->assertSame('new_request', $ar->type);
        $this->assertSame($request->id, $ar->borrowing_request_id);
        $this->assertSame(trans('notifications.new_request.title', [], 'ar'), $ar->title);
        $this->assertStringContainsString('Sara', $ar->body);
        $this->assertStringContainsString('Clean Code', $ar->body);
        $this->assertStringContainsString((string) $request->id, $ar->body);

        $en = AppNotification::where('user_id', $ownerEn->id)->firstOrFail();
        $this->assertSame('New borrowing request', $en->title);

        // the borrower is not told about his own request
        $this->assertDatabaseMissing('notifications', ['user_id' => $borrower->id]);
    }

    public function test_a_new_request_without_any_owner_does_nothing(): void
    {
        [$request] = $this->requestOf(User::factory()->create());

        $this->notifications->newRequest($request);

        $this->assertDatabaseCount('notifications', 0);
    }

    // ------------------------------------------------------------------ status

    public function test_a_status_change_notifies_the_borrower_in_his_language(): void
    {
        $owner = User::factory()->owner()->create();
        $borrower = User::factory()->english()->create();
        [$request] = $this->requestOf($borrower);

        $request->status = BorrowingRequestStatus::Sent;
        $request->save();

        $this->notifications->requestStatusChanged($request);

        $notification = AppNotification::where('user_id', $borrower->id)->firstOrFail();
        $this->assertSame('status_update', $notification->type);
        $this->assertSame('Your request was sent', $notification->title);
        $this->assertStringContainsString('Clean Code', $notification->body);
        $this->assertDatabaseMissing('notifications', ['user_id' => $owner->id]);
    }

    public function test_every_status_has_a_text_in_both_languages(): void
    {
        foreach (['ar', 'en'] as $locale) {
            foreach (['preparing', 'sent', 'received', 'returned', 'rejected', 'cancelled'] as $status) {
                $this->assertNotSame(
                    "notifications.status_update.{$status}.body",
                    trans("notifications.status_update.{$status}.body", [], $locale),
                    "Missing {$locale} text for {$status}"
                );
            }
        }
    }

    public function test_a_pending_request_sends_no_status_notification(): void
    {
        [$request] = $this->requestOf(User::factory()->create());

        $this->notifications->requestStatusChanged($request);

        $this->assertDatabaseCount('notifications', 0);
    }

    // ------------------------------------------------------------------ payment & return

    public function test_payment_notifications_follow_the_payment_status(): void
    {
        $borrower = User::factory()->english()->create();
        [$paidRequest] = $this->requestOf($borrower);
        [$unpaidRequest] = $this->requestOf($borrower, 'Other');
        Payment::factory()->paid()->for($paidRequest, 'borrowingRequest')->create(['amount' => 25]);
        Payment::factory()->for($unpaidRequest, 'borrowingRequest')->create();

        $this->notifications->paymentUpdated($paidRequest);
        $this->notifications->paymentUpdated($unpaidRequest);

        $paid = AppNotification::where('borrowing_request_id', $paidRequest->id)->firstOrFail();
        $this->assertSame('payment_updated', $paid->type);
        $this->assertSame('Payment confirmed', $paid->title);
        $this->assertStringContainsString('25.00', $paid->body);

        $unpaid = AppNotification::where('borrowing_request_id', $unpaidRequest->id)->firstOrFail();
        $this->assertSame('Payment status changed', $unpaid->title);
    }

    public function test_a_confirmed_return_notifies_the_borrower(): void
    {
        $borrower = User::factory()->create();
        [, $item] = $this->requestOf($borrower, 'Dune', status: ItemStatus::Returned);

        $this->notifications->returnConfirmed($item);

        $notification = AppNotification::where('user_id', $borrower->id)->firstOrFail();
        $this->assertSame('return_confirmed', $notification->type);
        $this->assertSame(trans('notifications.return_confirmed.title', [], 'ar'), $notification->title);
        $this->assertStringContainsString('Dune', $notification->body);
    }

    // ------------------------------------------------------------------ reminders

    public function test_a_reminder_says_how_many_days_are_left(): void
    {
        $borrower = User::factory()->english()->create();
        [$request] = $this->requestOf($borrower, 'Clean Code', now()->addDays(3)->toDateString(), ItemStatus::Borrowed);

        $this->assertTrue($this->notifications->returnReminder($request, $request->items()->get()));

        $notification = AppNotification::where('user_id', $borrower->id)->firstOrFail();
        $this->assertSame('return_reminder', $notification->type);
        $this->assertSame('Return date reminder', $notification->title);
        $this->assertStringContainsString('3 days', $notification->body);
        $this->assertStringContainsString('Clean Code', $notification->body);
    }

    public function test_a_reminder_on_the_due_day_and_after_it(): void
    {
        $borrower = User::factory()->english()->create();
        [$today] = $this->requestOf($borrower, 'A', now()->toDateString(), ItemStatus::Borrowed);
        [$late] = $this->requestOf($borrower, 'B', now()->subDays(2)->toDateString(), ItemStatus::Borrowed);

        $this->notifications->returnReminder($today, $today->items()->get());
        $this->notifications->returnReminder($late, $late->items()->get());

        $this->assertSame('Return date is today', AppNotification::where('borrowing_request_id', $today->id)->first()->title);

        $overdue = AppNotification::where('borrowing_request_id', $late->id)->first();
        $this->assertSame('Return date has passed', $overdue->title);
        $this->assertStringContainsString('2 days overdue', $overdue->body);
    }

    public function test_arabic_days_use_the_correct_plural_form(): void
    {
        $borrower = User::factory()->create(); // Arabic
        [$request] = $this->requestOf($borrower, 'كتاب', now()->addDays(2)->toDateString(), ItemStatus::Borrowed);

        $this->notifications->returnReminder($request, $request->items()->get());

        $this->assertStringContainsString('يومان', AppNotification::first()->body);
    }

    public function test_only_one_reminder_per_request_per_day(): void
    {
        $borrower = User::factory()->create();
        [$request] = $this->requestOf($borrower, 'Clean Code', now()->addDays(2)->toDateString(), ItemStatus::Borrowed);
        $items = $request->items()->get();

        $this->assertTrue($this->notifications->returnReminder($request, $items));
        $this->assertFalse($this->notifications->returnReminder($request, $items));
        $this->assertDatabaseCount('notifications', 1);

        $this->travel(1)->day();

        $this->assertTrue($this->notifications->returnReminder($request, $items));
        $this->assertDatabaseCount('notifications', 2);
    }

    public function test_no_reminder_without_items(): void
    {
        [$request] = $this->requestOf(User::factory()->create());

        $this->assertFalse($this->notifications->returnReminder($request, new Collection));
        $this->assertDatabaseCount('notifications', 0);
    }
}
