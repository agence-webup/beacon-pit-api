<?php

namespace App\Models;

use App\Support\Settings\Settings;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A new order announced by a sender. Only what the panel needs is kept: amount, item count, time, origin.
 *
 * `external_id` is the sender's own reference: pushing the same one twice does not create a second order.
 */
#[Fillable(['authorized_sender_id', 'external_id', 'amount', 'currency', 'items_count', 'ordered_at'])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory, MassPrunable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'items_count' => 'integer',
            'ordered_at' => 'datetime',
        ];
    }

    /**
     * Orders older than the retention (a year by default, set in the Configuration) are deleted every night: the panel only
     * counts recent ones, and an order is not kept longer than it is useful.
     *
     * @return Builder<Order>
     */
    public function prunable(): Builder
    {
        return static::query()->where('ordered_at', '<', now()->subDays(max(1, (int) Settings::get('orders.retention_days'))));
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(AuthorizedSender::class, 'authorized_sender_id');
    }
}
