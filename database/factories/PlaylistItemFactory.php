<?php

namespace Database\Factories;

use App\Models\Content;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Support\PlaylistDisplayMode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlaylistItem>
 */
class PlaylistItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'playlist_id' => Playlist::factory(),
            'content_id' => Content::factory(),
            'order' => 0,
            'duration_seconds' => 10,
            'display_mode' => PlaylistDisplayMode::Static,
            'direction' => null,
            'transition_duration_ms' => null,
            'enabled' => true,
        ];
    }
}
