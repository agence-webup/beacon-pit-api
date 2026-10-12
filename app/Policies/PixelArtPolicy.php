<?php

namespace App\Policies;

use App\Models\PixelArt;
use App\Models\User;

/**
 * Every user sees every drawing; only the author (or an administrator) changes a drawing made in the admin.
 * A drawing pushed by the website is never edited.
 */
class PixelArtPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, PixelArt $pixelArt): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, PixelArt $pixelArt): bool
    {
        return $this->ownsOrAdministers($user, $pixelArt);
    }

    public function delete(User $user, PixelArt $pixelArt): bool
    {
        return $this->ownsOrAdministers($user, $pixelArt);
    }

    private function ownsOrAdministers(User $user, PixelArt $pixelArt): bool
    {
        return $pixelArt->isDrawnInAdmin()
            && ($pixelArt->user_id === $user->id || $user->isAdmin());
    }
}
