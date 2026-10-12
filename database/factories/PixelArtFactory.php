<?php

namespace Database\Factories;

use App\Models\PixelArt;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PixelArt>
 */
class PixelArtFactory extends Factory
{
    /**
     * A drawing pushed by the website.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source' => PixelArt::SourceWebsite,
            'name' => null,
            'user_id' => null,
            'pixels' => [[1, 1, '#FF0000'], [2, 1, '#00FF00']],
        ];
    }

    /**
     * A drawing made in the admin by the given user (a new one by default).
     */
    public function drawnInAdmin(?User $author = null): static
    {
        return $this->state(fn (): array => [
            'source' => PixelArt::SourceAdmin,
            'name' => fake()->words(2, true),
            'user_id' => $author?->id ?? User::factory(),
        ]);
    }
}
