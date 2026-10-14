<?php

namespace App\Models;

use App\Observers\NavigationBadgeObserver;
use App\Support\AlertLevel;
use App\Support\Display\DisplayBlink;
use App\Support\Settings\Settings;
use Database\Factories\AlertFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * An alert raised by a sender, with a level ({@see AlertLevel}) and a short title for the panel.
 *
 * An alert is active until it is resolved, by the sender (through its `external_id`) or from the admin.
 * Raising the same `external_id` again updates the alert and reopens it.
 *
 * It targets the displays its sender named (`displays`), or every display when `all_displays` is set.
 */
#[Fillable(['authorized_sender_id', 'external_id', 'level', 'behavior', 'title', 'detail', 'all_displays', 'occurred_at', 'resolved_at'])]
#[ObservedBy(NavigationBadgeObserver::class)]
class Alert extends Model
{
    /** @use HasFactory<AlertFactory> */
    use HasFactory, MassPrunable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'all_displays' => 'boolean',
            'occurred_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<Alert>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNull('resolved_at');
    }

    /**
     * `blink` or `static`: the sender's choice, else only a critical alert blinks.
     */
    public function effectiveBehavior(): string
    {
        return $this->behavior ?? ($this->level === AlertLevel::Critical ? DisplayBlink::Blink : DisplayBlink::Static);
    }

    /**
     * Whether this alert must be shown on the display.
     */
    public function targetsDisplay(int $displayId): bool
    {
        return $this->all_displays || $this->displays->contains('id', $displayId);
    }

    public function isActive(): bool
    {
        return $this->resolved_at === null;
    }

    public function resolve(): void
    {
        if ($this->isActive()) {
            $this->forceFill(['resolved_at' => now()])->save();
        }
    }

    /**
     * Resolved alerts are dropped after a while; active ones are always kept.
     *
     * @return Builder<Alert>
     */
    public function prunable(): Builder
    {
        return static::query()->where('resolved_at', '<', now()->subDays(max(1, (int) Settings::get('alerts.retention_days'))));
    }

    /**
     * @return BelongsToMany<Display, $this>
     */
    public function displays(): BelongsToMany
    {
        return $this->belongsToMany(Display::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(AuthorizedSender::class, 'authorized_sender_id');
    }
}
