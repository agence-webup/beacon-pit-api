<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Active dynamic content on a display until {@see expires_at}.
 *
 * The WebSocket process re-renders this content on each refresh interval.
 */
#[Fillable([
    'display_id',
    'content_id',
    'duration_seconds',
    'refresh_interval_seconds',
    'expires_at',
    'last_refreshed_at',
])]
class DisplayStream extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'duration_seconds' => 'integer',
            'refresh_interval_seconds' => 'integer',
            'expires_at' => 'datetime',
            'last_refreshed_at' => 'datetime',
        ];
    }

    public function display(): BelongsTo
    {
        return $this->belongsTo(Display::class);
    }

    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    public function isExpired(?Carbon $at = null): bool
    {
        $moment = $at ?? now();

        return $this->expires_at !== null && $moment->greaterThanOrEqualTo($this->expires_at);
    }

    public function markRefreshed(?Carbon $at = null): void
    {
        $this->forceFill([
            'last_refreshed_at' => $at ?? now(),
        ])->save();
    }
}
