<?php

namespace App\Models;

use App\Support\Consumption\ConsumptionRecorder;
use App\Support\Consumption\ConsumptionStats;
use Database\Factories\ConsumptionReadingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One sample of a domestic consumption (electricity, water, gas) for a named place, pushed by a sender.
 *
 * Pushes of the same slot are merged by {@see ConsumptionRecorder}; totals and
 * averages are computed from the samples by {@see ConsumptionStats}.
 */
#[Fillable(['authorized_sender_id', 'location', 'kind', 'metric', 'value', 'unit', 'samples_count', 'measured_at', 'sampled_at'])]
class ConsumptionReading extends Model
{
    /** @use HasFactory<ConsumptionReadingFactory> */
    use HasFactory, MassPrunable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'decimal:3',
            'samples_count' => 'integer',
            'measured_at' => 'datetime',
            'sampled_at' => 'datetime',
        ];
    }

    /**
     * @return Builder<ConsumptionReading>
     */
    public function prunable(): Builder
    {
        return static::query()->where('sampled_at', '<', now()->subDays(max(1, (int) config('senders.consumption.retention_days', 400))));
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(AuthorizedSender::class, 'authorized_sender_id');
    }
}
