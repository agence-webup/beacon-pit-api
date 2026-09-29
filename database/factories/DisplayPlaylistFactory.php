<?php

namespace Database\Factories;

use App\Models\Display;
use App\Models\DisplayPlaylist;
use App\Models\Playlist;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DisplayPlaylist>
 */
class DisplayPlaylistFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'display_id' => Display::factory(),
            'playlist_id' => Playlist::factory(),
            'starts_at' => null,
            'ends_at' => null,
            'priority' => 0,
            'enabled' => true,
        ];
    }
}
