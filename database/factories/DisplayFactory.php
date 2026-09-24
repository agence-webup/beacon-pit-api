<?php

namespace Database\Factories;

use App\Models\Display;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Display>
 */
class DisplayFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->words(2, true),
            'identifier' => 'display-'.fake()->unique()->numerify('##'),
            'token_hash' => null,
            'width' => 64,
            'height' => 32,
            'enabled' => true,
            'last_seen_at' => null,
        ];
    }
}
