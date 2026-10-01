<?php

namespace Database\Factories;

use App\Models\AuthorizedSender;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'authorized_sender_id' => AuthorizedSender::factory(),
            'external_id' => null,
            'amount' => fake()->randomFloat(2, 5, 500),
            'currency' => 'EUR',
            'items_count' => fake()->numberBetween(1, 8),
            'ordered_at' => now(),
        ];
    }
}
