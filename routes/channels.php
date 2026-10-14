<?php

use App\Events\NavigationBadgesChanged;
use Illuminate\Support\Facades\Broadcast;

// Whoever may use the admin hears when a counter of the menu changes. The event carries nothing: the page then
// asks for the counters itself, which are filtered by what that user is allowed to see.
Broadcast::channel(NavigationBadgesChanged::Channel, fn ($user): bool => $user->is_active === true);
