<?php

namespace App\Policies;

use App\Models\ContentElement;
use App\Models\User;

class ContentElementPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, ContentElement $contentElement): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, ContentElement $contentElement): bool
    {
        return true;
    }

    public function delete(User $user, ContentElement $contentElement): bool
    {
        return true;
    }
}
