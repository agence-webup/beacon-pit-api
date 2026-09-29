<?php

namespace App\Policies;

use App\Models\PlaylistItem;
use App\Models\User;

class PlaylistItemPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, PlaylistItem $playlistItem): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, PlaylistItem $playlistItem): bool
    {
        return true;
    }

    public function delete(User $user, PlaylistItem $playlistItem): bool
    {
        return true;
    }
}
