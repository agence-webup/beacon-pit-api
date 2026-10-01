<?php

namespace Database\Factories;

use App\Models\AuthorizedSender;
use App\Models\ConsumptionReading;
use App\Support\ConsumptionKind;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConsumptionReading>
 */
class ConsumptionReadingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'authorized_sender_id' => AuthorizedSender::factory(),
            'location' => fake()->randomElement(['Salon', 'Cuisine', 'Garage']),
            'kind' => ConsumptionKind::Electricity,
            'metric' => 'instant',
            'value' => fake()->randomFloat(3, 0, 10),
            'unit' => 'kWh',
            'samples_count' => 1,
            'measured_at' => now(),
            'sampled_at' => now()->startOfMinute(),
        ];
    }
}
