<?php

namespace Database\Factories;

use App\Models\Content;
use App\Models\ContentElement;
use App\Support\ContentElementType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContentElement>
 */
class ContentElementFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'content_id' => Content::factory(),
            'element_type' => ContentElementType::Text,
            'position_x' => 0,
            'position_y' => 0,
            'width' => 16,
            'height' => 8,
            'color' => null,
            'data' => ['text' => '18°C'],
            'sort_order' => 0,
        ];
    }
}
