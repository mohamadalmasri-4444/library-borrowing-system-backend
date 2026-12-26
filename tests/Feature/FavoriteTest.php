<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FavoriteTest extends TestCase
{
    use RefreshDatabase;

    private function borrower(): User
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        return $user;
    }

    public function test_favorites_require_authentication(): void
    {
        $this->getJson('/api/favorites')->assertUnauthorized();
        $this->postJson('/api/favorites', ['book_id' => 1])->assertUnauthorized();
        $this->deleteJson('/api/favorites/1')->assertUnauthorized();
    }

    public function test_the_owner_cannot_use_favorites(): void
    {
        Sanctum::actingAs(User::factory()->owner()->create());

        $this->getJson('/api/favorites')->assertForbidden()->assertJsonPath('success', false);
    }

    public function test_a_book_can_be_added_to_favorites(): void
    {
        $user = $this->borrower();
        $book = Book::factory()->create();

        $this->postJson('/api/favorites', ['book_id' => $book->id])
            ->assertCreated()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('favorites', ['user_id' => $user->id, 'book_id' => $book->id]);
    }

    public function test_adding_the_same_book_twice_does_not_duplicate_it(): void
    {
        $user = $this->borrower();
        $book = Book::factory()->create();

        $this->postJson('/api/favorites', ['book_id' => $book->id])->assertCreated();
        $this->postJson('/api/favorites', ['book_id' => $book->id], ['Accept-Language' => 'en'])
            ->assertOk()
            ->assertJsonPath('message', 'Book is already in your favorites');

        $this->assertSame(1, $user->favorites()->count());
    }

    public function test_unknown_or_deleted_books_cannot_be_added(): void
    {
        $this->borrower();
        $deleted = Book::factory()->create();
        $deleted->delete();

        $this->postJson('/api/favorites', ['book_id' => 999999])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['book_id']);

        $this->postJson('/api/favorites', ['book_id' => $deleted->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['book_id']);

        $this->postJson('/api/favorites', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['book_id']);
    }

    public function test_the_list_contains_only_my_favorites_newest_first(): void
    {
        $user = $this->borrower();
        $other = User::factory()->create();
        $category = Category::factory()->create(['name' => 'Novels']);

        $first = Book::factory()->for($category)->create(['title' => 'First']);
        $second = Book::factory()->for($category)->create(['title' => 'Second']);
        $notMine = Book::factory()->create(['title' => 'Not mine']);
        $removed = Book::factory()->create(['title' => 'Removed']);

        $user->favorites()->create(['book_id' => $first->id]);
        $user->favorites()->create(['book_id' => $second->id]);
        $user->favorites()->create(['book_id' => $removed->id]);
        $other->favorites()->create(['book_id' => $notMine->id]);
        $removed->delete(); // a deleted book disappears from the list

        $this->getJson('/api/favorites')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.title', 'Second')
            ->assertJsonPath('data.1.title', 'First')
            ->assertJsonPath('data.0.is_favorite', true)
            ->assertJsonPath('data.0.category.name', 'Novels')
            ->assertJsonPath('meta.total', 2);
    }

    public function test_the_list_is_paginated(): void
    {
        $user = $this->borrower();
        Book::factory()->count(3)->create()->each(
            fn (Book $book) => $user->favorites()->create(['book_id' => $book->id])
        );

        $this->getJson('/api/favorites?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_a_favorite_can_be_removed(): void
    {
        $user = $this->borrower();
        $book = Book::factory()->create();
        $user->favorites()->create(['book_id' => $book->id]);

        $this->deleteJson("/api/favorites/{$book->id}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('favorites', ['user_id' => $user->id, 'book_id' => $book->id]);
    }

    public function test_removing_a_book_that_is_not_a_favorite_returns_404(): void
    {
        $this->borrower();
        $book = Book::factory()->create();

        $this->deleteJson("/api/favorites/{$book->id}")
            ->assertNotFound()
            ->assertJsonPath('success', false);
    }

    public function test_a_user_cannot_remove_another_users_favorite(): void
    {
        $other = User::factory()->create();
        $book = Book::factory()->create();
        $other->favorites()->create(['book_id' => $book->id]);

        $this->borrower();

        $this->deleteJson("/api/favorites/{$book->id}")->assertNotFound();
        $this->assertDatabaseHas('favorites', ['user_id' => $other->id, 'book_id' => $book->id]);
    }

    public function test_the_catalog_reflects_the_favorite_flag(): void
    {
        $user = $this->borrower();
        $book = Book::factory()->create();

        $this->getJson("/api/books/{$book->id}")->assertJsonPath('data.is_favorite', false);

        $this->postJson('/api/favorites', ['book_id' => $book->id])->assertCreated();

        $this->getJson("/api/books/{$book->id}")->assertJsonPath('data.is_favorite', true);
    }
}
