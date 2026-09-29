<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One display frame queued for a connected panel.
 *
 * The WebSocket process sends a pending row, then records the node ack or error.
 */
#[Fillable([
    'display_id',
    'frame_id',
    'payload',
    'status',
    'error_message',
    'sent_at',
    'acknowledged_at',
])]
class DisplayFrame extends Model
{
    public const Pending = 'pending';

    public const Sent = 'sent';

    public const Acknowledged = 'acknowledged';

    public const Rejected = 'rejected';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'sent_at' => 'datetime',
            'acknowledged_at' => 'datetime',
        ];
    }

    public function display(): BelongsTo
    {
        return $this->belongsTo(Display::class);
    }
}
