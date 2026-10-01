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
            'value' => fake()->randomFloat(3, 0, 10),
            'unit' => 'kWh',
            'measured_at' => now(),
        ];
    }
}
