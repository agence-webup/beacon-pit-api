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
        $display = $displayPlaylist->display;

        return $display instanceof Display && $display->user_id === $user->id;
    }
}
