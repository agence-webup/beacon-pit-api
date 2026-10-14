<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Tells the open admin pages that a counter of the menu (alerts, errors of the journal) may have changed.
 *
 * It carries no data: the page asks for the new counters itself, as the signed-in user. It is sent at once, not
 * queued, because no queue worker runs next to the WebSocket server that raises most of these changes.
 */
class NavigationBadgesChanged implements ShouldBroadcastNow
{
    use Dispatchable;

    public const Channel = 'admin.navigation';

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel(self::Channel);
    }

    public function broadcastAs(): string
    {
        return 'badges.changed';
    }
}
