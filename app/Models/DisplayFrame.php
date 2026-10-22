<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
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
    use MassPrunable;

    public const Pending = 'pending';

    public const Sent = 'sent';

    public const Acknowledged = 'acknowledged';

    public const Rejected = 'rejected';

    /**
     * Frames the panel has dealt with are only kept for a short while; a frame still waiting for a panel that has
     * been away for a day is obsolete.
     */
    public function prunable(): Builder
    {
        return static::query()->where(fn (Builder $query) => $query
            ->where('status', '!=', self::Pending)->where('created_at', '<', now()->subHour())
            ->orWhere('created_at', '<', now()->subDay()));
    }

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
