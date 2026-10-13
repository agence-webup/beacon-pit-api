<?php

namespace App\Models;

use App\Support\Domotics\DomoticsSampleRecorder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The history of a home measure (temperature, humidity) for a named place: one sample per time slot.
 *
 * Pushes of the same slot are merged by {@see DomoticsSampleRecorder}; the daily, weekly and monthly
 * statistics of the Domotics module are computed from these samples.
 */
#[Fillable(['authorized_sender_id', 'location', 'metric', 'value', 'min_value', 'max_value', 'samples_count', 'sampled_at'])]
class DomoticsSample extends Model
{
    use MassPrunable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'min_value' => 'decimal:2',
            'max_value' => 'decimal:2',
            'samples_count' => 'integer',
            'sampled_at' => 'datetime',
        ];
    }

    /**
     * @return Builder<DomoticsSample>
     */
    public function prunable(): Builder
    {
        return static::query()->where('sampled_at', '<', now()->subDays(max(1, (int) config('senders.domotics.history_retention_days', 400))));
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(AuthorizedSender::class, 'authorized_sender_id');
    }
}
