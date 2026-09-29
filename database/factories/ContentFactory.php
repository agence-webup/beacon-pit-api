<?php

namespace Database\Factories;

use App\Models\Content;
use App\Support\ContentType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Content>
 */
class ContentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(3, true),
            'content_type' => ContentType::Weather,
            'enabled' => true,
            'description' => fake()->optional()->sentence(),
            'settings' => null,
        ];
    }
}
