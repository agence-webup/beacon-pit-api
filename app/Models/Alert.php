<?php

namespace App\Models;

use App\Support\AlertLevel;
use Database\Factories\AlertFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An alert raised by a sender, with a level ({@see AlertLevel}) and a short title for the panel.
 */
#[Fillable(['authorized_sender_id', 'level', 'title', 'detail', 'occurred_at'])]
class Alert extends Model
{
    /** @use HasFactory<AlertFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
        ];
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(AuthorizedSender::class, 'authorized_sender_id');
    }
}
