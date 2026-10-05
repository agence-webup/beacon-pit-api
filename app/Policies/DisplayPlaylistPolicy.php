<?php

namespace App\Policies;

use App\Models\Display;
use App\Models\DisplayPlaylist;
use App\Models\User;

class DisplayPlaylistPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, DisplayPlaylist $displayPlaylist): bool
    {
        return $this->ownsDisplay($user, $displayPlaylist);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, DisplayPlaylist $displayPlaylist): bool
    {
        return $this->ownsDisplay($user, $displayPlaylist);
    }

    public function delete(User $user, DisplayPlaylist $displayPlaylist): bool
    {
        return $this->ownsDisplay($user, $displayPlaylist);
    }

    protected function ownsDisplay(User $user, DisplayPlaylist $displayPlaylist): bool
    {
        // Every user manages every display (internal tool): only a missing display makes the assignment unusable.
        return $displayPlaylist->display instanceof Display;
    }
}
