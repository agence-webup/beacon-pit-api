<?php

namespace App\Policies;

use App\Models\Display;
use App\Models\User;

/**
 * The app is an internal tool: every signed-in user sees and manages every display.
 * `user_id` only remembers who created it.
 *
 * This is a decision, not an oversight (see "Droits et partage" in the README): the panels are shared equipment of
 * one team, and what protects them is that accounts are few, named, behind two-factor authentication and audited.
 * Before giving accounts to people outside that team, scope the queries of the resources to the owner here and in
 * the resources, and extend AdminAccessTest accordingly.
 */
class DisplayPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Display $display): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Display $display): bool
    {
        return true;
    }

    public function delete(User $user, Display $display): bool
    {
        return true;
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
