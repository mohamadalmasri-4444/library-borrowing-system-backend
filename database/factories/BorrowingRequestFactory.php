<?php

namespace Database\Factories;

use App\Enums\BorrowingRequestStatus;
use App\Models\BorrowingRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BorrowingRequest>
 */
class BorrowingRequestFactory extends Factory
{
    protected $model = BorrowingRequest::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'delivery_address' => fake()->address(),
            'location_details' => null,
        ];
    }

    public function status(BorrowingRequestStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }
}
