<?php

namespace Database\Factories;

use App\Models\Alert;
use App\Models\AuthorizedSender;
use App\Support\AlertLevel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Alert>
 */
class AlertFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'authorized_sender_id' => AuthorizedSender::factory(),
            'external_id' => null,
            'level' => fake()->randomElement(AlertLevel::all()),
            'title' => fake()->sentence(3),
            'detail' => fake()->optional()->sentence(),
            'occurred_at' => now(),
            'resolved_at' => null,
        ];
    }
}
