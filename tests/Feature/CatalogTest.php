<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    private function borrower(): User
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        return $user;
    }

    // ------------------------------------------------------------------ access

    public function test_catalog_requires_authentication(): void
    {
        $book = Book::factory()->create();

        $this->getJson('/api/categories')->assertUnauthorized();
        $this->getJson('/api/books')->assertUnauthorized();
        $this->getJson("/api/books/{$book->id}")->assertUnauthorized();
    }

    // ------------------------------------------------------------------ categories

    public function test_categories_are_listed_by_name_with_their_book_count(): void
    {
        $this->borrower();

        $novels = Category::factory()->create(['name' => 'Novels']);
        $art = Category::factory()->create(['name' => 'Art']);
        Book::factory()->count(2)->for($novels)->create();
        Book::factory()->for($novels)->create()->delete(); // soft-deleted: not counted

        $this->getJson('/api/categories')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Art')
            ->assertJsonPath('data.0.books_count', 0)
            ->assertJsonPath('data.1.name', 'Novels')
            ->assertJsonPath('data.1.books_count', 2);
    }

    // ------------------------------------------------------------------ list & pagination

    public function test_books_are_paginated_with_meta(): void
    {
        $this->borrower();
        Book::factory()->count(3)->create();

        $this->getJson('/api/books?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonStructure(['data' => [['id', 'title', 'author', 'description', 'rental_price', 'category', 'available_quantity', 'is_available', 'is_favorite']]]);
    }

    public function test_per_page_is_limited_to_fifty(): void
    {
        $this->borrower();

        $this->getJson('/api/books?per_page=100')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['per_page']);
    }

    public function test_inventory_details_are_visible_to_the_owner_only(): void
    {
        $book = Book::factory()->create(['total_quantity' => 5, 'reserved_quantity' => 1, 'borrowed_quantity' => 1]);

        $this->borrower();
        $this->getJson("/api/books/{$book->id}")
            ->assertOk()
            ->assertJsonPath('data.available_quantity', 3)
            ->assertJsonMissingPath('data.total_quantity')
            ->assertJsonMissingPath('data.reserved_quantity')
            ->assertJsonMissingPath('data.borrowed_quantity');

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::factory()->owner()->create());

        $this->getJson("/api/books/{$book->id}")
            ->assertOk()
            ->assertJsonPath('data.total_quantity', 5)
            ->assertJsonPath('data.reserved_quantity', 1)
            ->assertJsonPath('data.borrowed_quantity', 1);
    }

    // ------------------------------------------------------------------ search & filters

    public function test_search_matches_title_author_and_category_name(): void
    {
        $this->borrower();

        $programming = Category::factory()->create(['name' => 'Programming']);
        $history = Category::factory()->create(['name' => 'History']);
        Book::factory()->for($programming)->create(['title' => 'Clean Code', 'author' => 'Robert Martin']);
        Book::factory()->for($history)->create(['title' => 'The Silk Road', 'author' => 'Peter Frankopan']);

        // by title (case-insensitive)
        $this->getJson('/api/books?search=clean')->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Clean Code');
        // by author
        $this->getJson('/api/books?search=Frankopan')->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'The Silk Road');
        // by category name
        $this->getJson('/api/books?search=program')->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Clean Code');
        // nothing found: still a successful, empty answer
        $this->getJson('/api/books?search=zzzz')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);
    }

    public function test_search_works_with_arabic_text(): void
    {
        $this->borrower();
        Book::factory()->create(['title' => 'الأمير الصغير', 'author' => 'أنطوان دو سانت']);
        Book::factory()->create(['title' => 'Other book']);

        $this->getJson('/api/books?search='.urlencode('الصغير'))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'الأمير الصغير');
    }

    public function test_like_wildcards_in_the_search_term_are_treated_as_plain_text(): void
    {
        $this->borrower();
        Book::factory()->create(['title' => '100% Real']);
        Book::factory()->create(['title' => '1000 Tips']);

        $this->getJson('/api/books?search='.urlencode('100%'))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', '100% Real');
    }

    public function test_books_can_be_filtered_by_category_and_author(): void
    {
        $this->borrower();

        $a = Category::factory()->create();
        $b = Category::factory()->create();
        Book::factory()->for($a)->create(['author' => 'Ali Hassan']);
        Book::factory()->for($b)->create(['author' => 'Sara Omar']);

        $this->getJson("/api/books?category_id={$a->id}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.category_id', $a->id);
        $this->getJson('/api/books?author=omar')->assertJsonCount(1, 'data')->assertJsonPath('data.0.author', 'Sara Omar');
    }

    public function test_unknown_category_is_a_validation_error(): void
    {
        $this->borrower();

        $this->getJson('/api/books?category_id=999999')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['category_id']);
    }

    public function test_available_filter_hides_books_without_free_copies(): void
    {
        $this->borrower();
        Book::factory()->create(['title' => 'Free copies']);
        Book::factory()->unavailable()->create(['title' => 'All taken']);

        $this->getJson('/api/books')->assertJsonCount(2, 'data');

        $this->getJson('/api/books?available=1')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Free copies')
            ->assertJsonPath('data.0.is_available', true);
    }

    public function test_books_can_be_sorted(): void
    {
        $this->borrower();
        Book::factory()->create(['title' => 'B', 'rental_price' => 30]);
        Book::factory()->create(['title' => 'A', 'rental_price' => 10]);
        Book::factory()->create(['title' => 'C', 'rental_price' => 20]);

        $this->getJson('/api/books?sort=title')->assertJsonPath('data.0.title', 'A');
        $this->getJson('/api/books?sort=price_asc')->assertJsonPath('data.0.rental_price', 10.0);
        $this->getJson('/api/books?sort=price_desc')->assertJsonPath('data.0.rental_price', 30.0);
        $this->getJson('/api/books?sort=nonsense')->assertStatus(422)->assertJsonValidationErrors(['sort']);
    }

    public function test_soft_deleted_books_are_not_listed(): void
    {
        $this->borrower();
        Book::factory()->create(['title' => 'Visible']);
        Book::factory()->create(['title' => 'Removed'])->delete();

        $this->getJson('/api/books')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Visible');
    }

    // ------------------------------------------------------------------ details

    public function test_book_details_include_the_category_and_favorite_flag(): void
    {
        $user = $this->borrower();
        $category = Category::factory()->create(['name' => 'Science']);
        $fav = Book::factory()->for($category)->create();
        $other = Book::factory()->for($category)->create();
        $user->favorites()->create(['book_id' => $fav->id]);

        $this->getJson("/api/books/{$fav->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $fav->id)
            ->assertJsonPath('data.category.name', 'Science')
            ->assertJsonPath('data.is_favorite', true);

        $this->getJson("/api/books/{$other->id}")->assertJsonPath('data.is_favorite', false);

        $this->getJson('/api/books')
            ->assertJsonPath('data.0.is_favorite', fn ($value) => is_bool($value));
    }

    public function test_favorite_flag_belongs_to_the_current_user_only(): void
    {
        $someoneElse = User::factory()->create();
        $book = Book::factory()->create();
        $someoneElse->favorites()->create(['book_id' => $book->id]);

        $this->borrower();

        $this->getJson("/api/books/{$book->id}")->assertJsonPath('data.is_favorite', false);
    }

    public function test_missing_or_deleted_book_returns_404_in_the_requested_language(): void
    {
        $this->borrower();
        $deleted = Book::factory()->create();
        $deleted->delete();

        $this->getJson('/api/books/999999', ['Accept-Language' => 'en'])
            ->assertNotFound()
            ->assertExactJson(['success' => false, 'message' => 'The requested resource was not found']);

        $this->getJson("/api/books/{$deleted->id}")->assertNotFound();
    }
}
