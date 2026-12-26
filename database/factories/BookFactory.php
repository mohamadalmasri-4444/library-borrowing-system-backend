<?php

namespace Database\Factories;

use App\Models\Book;
use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Book>
 */
class BookFactory extends Factory
{
    protected $model = Book::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'title' => fake()->unique()->sentence(3),
            'author' => fake()->name(),
            'description' => fake()->paragraph(),
            'rental_price' => fake()->randomFloat(2, 1, 50),
            'total_quantity' => 5,
            'reserved_quantity' => 0,
            'borrowed_quantity' => 0,
        ];
    }

    /** Every copy is reserved or borrowed: nothing is available to borrow. */
    public function unavailable(): static
    {
        return $this->state(fn () => [
            'total_quantity' => 3,
            'reserved_quantity' => 1,
            'borrowed_quantity' => 2,
        ]);
    }
}
