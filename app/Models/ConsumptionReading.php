<?php

namespace App\Models;

use Database\Factories\ConsumptionReadingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A domestic consumption reading (electricity, water, gas) for a named place, pushed by a sender.
 */
#[Fillable(['authorized_sender_id', 'location', 'kind', 'value', 'unit', 'measured_at'])]
class ConsumptionReading extends Model
{
    /** @use HasFactory<ConsumptionReadingFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'decimal:3',
            'measured_at' => 'datetime',
        ];
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(AuthorizedSender::class, 'authorized_sender_id');
    }
}
