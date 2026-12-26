<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\Category;
use Illuminate\Database\Seeder;

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            [
                'name' => 'Programming',
                'description' => 'Software engineering, architecture, and clean code.',
            ],
            [
                'name' => 'Literature',
                'description' => 'Novels, classics, and modern storytelling.',
            ],
            [
                'name' => 'History',
                'description' => 'Civilizations, trade routes, and historical analysis.',
            ],
        ];

        $categoryModels = [];
        foreach ($categories as $data) {
            $categoryModels[$data['name']] = Category::firstOrCreate(
                ['name' => $data['name']],
                ['description' => $data['description']]
            );
        }

        $books = [
            [
                'category' => 'Programming',
                'title' => 'Clean Code',
                'author' => 'Robert C. Martin',
                'description' => 'Practical principles for writing maintainable software.',
                'rental_price' => 5.00,
                'total_quantity' => 4,
            ],
            [
                'category' => 'Literature',
                'title' => 'The Little Prince',
                'author' => 'Antoine de Saint-Exupery',
                'description' => 'A short philosophical novella.',
                'rental_price' => 3.00,
                'total_quantity' => 5,
            ],
            [
                'category' => 'History',
                'title' => 'The Silk Road',
                'author' => 'Peter Frankopan',
                'description' => 'A survey of global trade and cultural exchange.',
                'rental_price' => 6.00,
                'total_quantity' => 3,
            ],
        ];

        foreach ($books as $bookData) {
            $category = $categoryModels[$bookData['category']];

            Book::firstOrCreate(
                ['title' => $bookData['title'], 'author' => $bookData['author']],
                [
                    'category_id' => $category->id,
                    'description' => $bookData['description'],
                    'rental_price' => $bookData['rental_price'],
                    'total_quantity' => $bookData['total_quantity'],
                    'reserved_quantity' => 0,
                    'borrowed_quantity' => 0,
                ]
            );
        }
    }
}
