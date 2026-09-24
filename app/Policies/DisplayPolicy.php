<?php

namespace App\Policies;

use App\Models\Display;
use App\Models\User;

class DisplayPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Display $display): bool
    {
        return $user->id === $display->user_id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Display $display): bool
    {
        return $user->id === $display->user_id;
    }

    public function delete(User $user, Display $display): bool
    {
        return $user->id === $display->user_id;
    }

    public function restore(User $user, Display $display): bool
    {
        return false;
    }

    public function forceDelete(User $user, Display $display): bool
    {
        return false;
    }
}
