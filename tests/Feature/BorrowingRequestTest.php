<?php

namespace Tests\Feature;

use App\Enums\BorrowingRequestStatus;
use App\Enums\ItemStatus;
use App\Models\Book;
use App\Models\BorrowingRequest;
use App\Models\BorrowingRequestItem;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BorrowingRequestTest extends TestCase
{
    use RefreshDatabase;

    private function borrower(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        Sanctum::actingAs($user);

        return $user;
    }

    /** @param  array<int, Book>  $books */
    private function payload(array $books, array $overrides = []): array
    {
        return array_merge([
            'delivery_address' => 'Damascus, Mazzeh, Building 12',
            'location_details' => '3rd floor',
            'payment_method' => 'cash',
            'payment_note' => null,
            'items' => collect($books)->map(fn (Book $book) => [
                'book_id' => $book->id,
                'expected_return_date' => now()->addDays(7)->toDateString(),
            ])->values()->all(),
        ], $overrides);
    }

    // ------------------------------------------------------------------ create

    public function test_a_borrower_can_create_a_request_for_several_books(): void
    {
        $borrower = $this->borrower();
        $owner = User::factory()->owner()->create();
        $a = Book::factory()->create(['rental_price' => 10.50, 'total_quantity' => 2]);
        $b = Book::factory()->create(['rental_price' => 4.25]);

        // The language comes from the Accept-Language header (the test client sends "en" by default).
        $this->postJson('/api/borrowing-requests', $this->payload([$a, $b]), ['Accept-Language' => 'ar'])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.status_label', 'قيد المراجعة')
            ->assertJsonPath('data.delivery_address', 'Damascus, Mazzeh, Building 12')
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.book.title', $a->title)
            ->assertJsonPath('data.items.0.price_at_request', 10.5)
            ->assertJsonPath('data.items.0.item_status', 'pending')
            ->assertJsonPath('data.payment.amount', 14.75)
            ->assertJsonPath('data.payment.payment_method', 'cash')
            ->assertJsonPath('data.payment.payment_status', 'unpaid')
            ->assertJsonPath('data.total_amount', 14.75)
            ->assertJsonMissingPath('data.borrower');

        $this->assertDatabaseHas('borrowing_requests', ['user_id' => $borrower->id, 'status' => 'pending']);

        // the copies are reserved and every reservation is recorded
        $this->assertSame(1, $a->refresh()->reserved_quantity);
        $this->assertSame(1, $b->refresh()->reserved_quantity);
        $this->assertDatabaseCount('inventory_movements', 2);

        // the owner is told, the borrower is not
        $this->assertDatabaseHas('notifications', ['user_id' => $owner->id, 'type' => 'new_request']);
        $this->assertDatabaseMissing('notifications', ['user_id' => $borrower->id]);
    }

    public function test_the_price_is_frozen_when_the_request_is_created(): void
    {
        $this->borrower();
        $book = Book::factory()->create(['rental_price' => 8]);

        $id = $this->postJson('/api/borrowing-requests', $this->payload([$book]))->json('data.id');

        $book->update(['rental_price' => 99]);

        $this->getJson("/api/borrowing-requests/{$id}")
            ->assertJsonPath('data.items.0.price_at_request', 8.0)
            ->assertJsonPath('data.total_amount', 8.0);
    }

    public function test_the_response_follows_the_requested_language(): void
    {
        $this->borrower();
        $book = Book::factory()->create();

        $this->postJson('/api/borrowing-requests', $this->payload([$book], ['payment_method' => 'sham_cash']), ['Accept-Language' => 'en'])
            ->assertCreated()
            ->assertJsonPath('message', 'Borrowing request submitted successfully')
            ->assertJsonPath('data.status_label', 'Pending review')
            ->assertJsonPath('data.payment.payment_method_label', 'Sham Cash')
            ->assertJsonPath('data.payment.payment_status_label', 'Unpaid');
    }

    public function test_only_a_borrower_can_create_a_request(): void
    {
        Sanctum::actingAs(User::factory()->owner()->create());
        $book = Book::factory()->create();

        $this->postJson('/api/borrowing-requests', $this->payload([$book]))->assertForbidden();
        $this->assertDatabaseCount('borrowing_requests', 0);
    }

    public function test_nothing_is_saved_when_one_book_is_not_available(): void
    {
        $this->borrower();
        User::factory()->owner()->create();
        $free = Book::factory()->create(['total_quantity' => 1]);
        $taken = Book::factory()->unavailable()->create();

        $response = $this->postJson('/api/borrowing-requests', $this->payload([$free, $taken]))
            ->assertStatus(409)
            ->assertJsonPath('success', false);

        $this->assertStringContainsString($taken->title, $response->json('message'));

        $this->assertDatabaseCount('borrowing_requests', 0);
        $this->assertDatabaseCount('borrowing_request_items', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertSame(0, $free->refresh()->reserved_quantity);
    }

    public function test_the_last_copy_goes_to_the_first_borrower_only(): void
    {
        $book = Book::factory()->create(['total_quantity' => 1]);

        $this->borrower();
        $this->postJson('/api/borrowing-requests', $this->payload([$book]))->assertCreated();

        $this->app['auth']->forgetGuards();
        $this->borrower();
        $this->postJson('/api/borrowing-requests', $this->payload([$book]))->assertStatus(409);

        $this->assertDatabaseCount('borrowing_requests', 1);
    }

    // ------------------------------------------------------------------ validation

    public function test_the_request_data_is_validated(): void
    {
        $this->borrower();
        $book = Book::factory()->create();
        $deleted = Book::factory()->create();
        $deleted->delete();

        $post = fn (array $data) => $this->postJson('/api/borrowing-requests', $data);

        $post([])->assertStatus(422)->assertJsonValidationErrors(['delivery_address', 'payment_method', 'items']);

        $post($this->payload([$book], ['items' => []]))->assertJsonValidationErrors(['items']);
        $post($this->payload([$book], ['delivery_address' => '']))->assertJsonValidationErrors(['delivery_address']);
        $post($this->payload([$book], ['payment_method' => 'bitcoin']))->assertJsonValidationErrors(['payment_method']);

        // the same book twice
        $post($this->payload([$book, $book]))->assertJsonValidationErrors(['items.0.book_id']);

        // unknown or deleted book
        $post($this->payload([$deleted]))->assertJsonValidationErrors(['items.0.book_id']);
        $unknown = $this->payload([$book]);
        $unknown['items'][0]['book_id'] = 999999;
        $post($unknown)->assertJsonValidationErrors(['items.0.book_id']);

        $this->assertDatabaseCount('borrowing_requests', 0);
    }

    public function test_the_return_date_must_be_in_the_future_and_within_the_limit(): void
    {
        config(['library.max_borrow_days' => 10]);
        $this->borrower();
        $book = Book::factory()->create();

        $withDate = function (string $date) use ($book) {
            $payload = $this->payload([$book]);
            $payload['items'][0]['expected_return_date'] = $date;

            return $this->postJson('/api/borrowing-requests', $payload);
        };

        $withDate(now()->toDateString())->assertJsonValidationErrors(['items.0.expected_return_date']);
        $withDate(now()->subDay()->toDateString())->assertJsonValidationErrors(['items.0.expected_return_date']);
        $withDate(now()->addDays(11)->toDateString())->assertJsonValidationErrors(['items.0.expected_return_date']);
        $withDate('not-a-date')->assertJsonValidationErrors(['items.0.expected_return_date']);

        $withDate(now()->addDay()->toDateString())->assertCreated();
    }

    public function test_the_number_of_books_per_request_is_limited(): void
    {
        config(['library.max_items_per_request' => 2]);
        $this->borrower();
        $books = Book::factory()->count(3)->create()->all();

        $this->postJson('/api/borrowing-requests', $this->payload($books))->assertJsonValidationErrors(['items']);
    }

    // ------------------------------------------------------------------ list

    public function test_a_borrower_sees_only_his_own_requests_newest_first(): void
    {
        $me = $this->borrower();
        $other = User::factory()->create();

        $older = BorrowingRequest::factory()->for($me, 'user')->create();
        $newer = BorrowingRequest::factory()->for($me, 'user')->create();
        BorrowingRequest::factory()->for($other, 'user')->create();

        $this->getJson('/api/borrowing-requests')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.1.id', $older->id)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonMissingPath('data.0.borrower');

        // a borrower cannot widen the list by asking for somebody else
        $this->getJson("/api/borrowing-requests?user_id={$other->id}")->assertJsonCount(2, 'data');
    }

    public function test_requests_can_be_filtered_by_status_scope_and_date(): void
    {
        $me = $this->borrower();

        $active = BorrowingRequest::factory()->for($me, 'user')->create(['created_at' => '2026-12-10 10:00:00']);
        $sent = BorrowingRequest::factory()->for($me, 'user')->status(BorrowingRequestStatus::Sent)->create(['created_at' => '2026-12-11 10:00:00']);
        $returned = BorrowingRequest::factory()->for($me, 'user')->status(BorrowingRequestStatus::Returned)->create(['created_at' => '2026-12-12 10:00:00']);
        $rejected = BorrowingRequest::factory()->for($me, 'user')->status(BorrowingRequestStatus::Rejected)->create(['created_at' => '2026-12-13 10:00:00']);

        $ids = fn (string $query) => collect($this->getJson("/api/borrowing-requests?{$query}")->assertOk()->json('data'))->pluck('id')->sort()->values()->all();

        $this->assertSame([$returned->id], $ids('status=returned'));
        $this->assertSame([$active->id, $sent->id], $ids('scope=active'));
        $this->assertSame([$returned->id, $rejected->id], $ids('scope=archive'));
        $this->assertSame([$sent->id, $returned->id], $ids('from=2026-12-11&to=2026-12-12'));
        $this->assertSame([$rejected->id], $ids('from=2026-12-13'));

        $this->getJson('/api/borrowing-requests?status=nonsense')->assertStatus(422)->assertJsonValidationErrors(['status']);
        $this->getJson('/api/borrowing-requests?scope=nonsense')->assertStatus(422)->assertJsonValidationErrors(['scope']);
        $this->getJson('/api/borrowing-requests?from=2026-12-12&to=2026-12-01')->assertStatus(422)->assertJsonValidationErrors(['to']);
    }

    public function test_the_list_is_paginated(): void
    {
        $me = $this->borrower();
        BorrowingRequest::factory()->count(3)->for($me, 'user')->create();

        $this->getJson('/api/borrowing-requests?per_page=2')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.last_page', 2);

        $this->getJson('/api/borrowing-requests?per_page=100')->assertStatus(422);
    }

    public function test_the_owner_sees_every_request_with_the_borrower_and_can_filter_by_user(): void
    {
        $owner = User::factory()->owner()->create();
        $sara = User::factory()->create(['name' => 'Sara']);
        $ali = User::factory()->create(['name' => 'Ali']);
        BorrowingRequest::factory()->for($sara, 'user')->create();
        BorrowingRequest::factory()->for($ali, 'user')->create();
        Sanctum::actingAs($owner);

        $this->getJson('/api/borrowing-requests')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.borrower.name', 'Ali');

        $this->getJson("/api/borrowing-requests?user_id={$sara->id}")
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.borrower.name', 'Sara');
    }

    // ------------------------------------------------------------------ details

    public function test_the_details_show_items_and_payment(): void
    {
        $me = $this->borrower();
        $request = BorrowingRequest::factory()->for($me, 'user')->create();
        BorrowingRequestItem::factory()->for($request, 'borrowingRequest')->create(['price_at_request' => 12]);
        Payment::factory()->for($request, 'borrowingRequest')->paid()->create(['amount' => 12]);

        $this->getJson("/api/borrowing-requests/{$request->id}", ['Accept-Language' => 'ar'])
            ->assertOk()
            ->assertJsonPath('data.id', $request->id)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items_count', 1)
            ->assertJsonPath('data.payment.payment_status', 'paid')
            ->assertJsonPath('data.payment.payment_status_label', 'مدفوع')
            ->assertJsonPath('data.total_amount', 12.0);
    }

    public function test_an_overdue_borrowed_item_is_flagged(): void
    {
        $me = $this->borrower();
        $request = BorrowingRequest::factory()->for($me, 'user')->status(BorrowingRequestStatus::Received)->create();
        BorrowingRequestItem::factory()->for($request, 'borrowingRequest')
            ->status(ItemStatus::Borrowed)->dueOn(now()->subDays(2)->toDateString())->create();
        BorrowingRequestItem::factory()->for($request, 'borrowingRequest')
            ->status(ItemStatus::Borrowed)->dueOn(now()->toDateString())->create();

        $items = $this->getJson("/api/borrowing-requests/{$request->id}")->json('data.items');

        $this->assertTrue($items[0]['is_overdue']);
        $this->assertFalse($items[1]['is_overdue']); // due today is not late yet
    }

    public function test_a_borrower_cannot_open_another_borrowers_request(): void
    {
        $this->borrower();
        $theirs = BorrowingRequest::factory()->create();

        $this->getJson("/api/borrowing-requests/{$theirs->id}", ['Accept-Language' => 'en'])
            ->assertNotFound()
            ->assertExactJson(['success' => false, 'message' => 'Borrowing request not found']);

        $this->getJson('/api/borrowing-requests/999999')->assertNotFound();
    }

    public function test_the_owner_can_open_any_request(): void
    {
        $request = BorrowingRequest::factory()->create();
        Sanctum::actingAs(User::factory()->owner()->create());

        $this->getJson("/api/borrowing-requests/{$request->id}")
            ->assertOk()
            ->assertJsonPath('data.borrower.id', $request->user_id);
    }

    public function test_requests_require_authentication(): void
    {
        $this->getJson('/api/borrowing-requests')->assertUnauthorized();
        $this->getJson('/api/borrowing-requests/1')->assertUnauthorized();
        $this->postJson('/api/borrowing-requests', [])->assertUnauthorized();
    }
}
