<?php

namespace App\Models;

use App\Observers\NavigationBadgeObserver;
use App\Support\Settings\Settings;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something worth remembering about a display: a change of what it shows, or an error.
 *
 * Re-renders of a dynamic content (a clock ticking) are not events. {@see connection()} lists the types about
 * the WebSocket link, which the dashboard feed leaves out.
 */
#[Fillable(['display_id', 'type', 'content_name', 'message', 'display_history_id', 'created_at'])]
#[ObservedBy(NavigationBadgeObserver::class)]
class DisplayEvent extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    /** A content was sent to the panel. */
    public const Shown = 'shown';

    /** A temporary content ended and the panel went back to the previous one. */
    public const Restored = 'restored';

    /** A temporary content ended and the panel was blanked. */
    public const Ended = 'ended';

    /** The panel was blanked from the admin. */
    public const Stopped = 'stopped';

    /** The displayed content was disabled or deleted and the panel was blanked. */
    public const Removed = 'removed';

    /** An alert raised by a sender took over the panel. */
    public const Alert = 'alert';

    /** The panel connected to the WebSocket server. */
    public const Connected = 'connected';

    /** The panel's connection was lost or closed. */
    public const Disconnected = 'disconnected';

    /** The panel or the server refused a frame. */
    public const Error = 'error';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /**
     * The exact image of a broadcast or alert, until the history purges it.
     */
    public function history(): BelongsTo
    {
        return $this->belongsTo(DisplayHistory::class, 'display_history_id');
    }

    public function display(): BelongsTo
    {
        return $this->belongsTo(Display::class);
    }

    /**
     * @return Builder<DisplayEvent>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(max(1, (int) Settings::get('events.retention_days'))));
    }

    /**
     * @return list<string>
     */
    public static function connection(): array
    {
        return [self::Connected, self::Disconnected];
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return collect(self::types())->mapWithKeys(fn (string $type): array => [$type => self::label($type)])->all();
    }

    /**
     * @return list<string>
     */
    public static function types(): array
    {
        return [self::Shown, self::Restored, self::Ended, self::Stopped, self::Removed, self::Alert, self::Connected, self::Disconnected, self::Error];
    }

    public static function label(string $type): string
    {
        return match ($type) {
            self::Shown => __('Diffusion'),
            self::Restored => __('Retour au contenu'),
            self::Ended => __('Fin de diffusion'),
            self::Stopped => __('Panneau effacé'),
            self::Removed => __('Contenu retiré'),
            self::Alert => __('Alerte'),
            self::Connected => __('Panneau connecté'),
            self::Disconnected => __('Panneau déconnecté'),
            self::Error => __('Erreur'),
            default => $type,
        };
    }

    public static function color(string $type): string
    {
        return match ($type) {
            self::Shown, self::Restored, self::Connected => 'success',
            self::Error, self::Alert => 'danger',
            self::Removed, self::Disconnected => 'warning',
            default => 'gray',
        };
    }
}
