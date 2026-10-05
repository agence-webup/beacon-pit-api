<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The latest value of a home measure (temperature, humidity) for a named place, pushed by a sender.
 *
 * One row per sender, place and metric: a new push replaces the value unless it is older than the stored one.
 */
#[Fillable(['authorized_sender_id', 'location', 'metric', 'value', 'measured_at'])]
class DomoticsReading extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'measured_at' => 'datetime',
        ];
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(AuthorizedSender::class, 'authorized_sender_id');
    }
}
