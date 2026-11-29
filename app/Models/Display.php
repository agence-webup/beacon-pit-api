<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Support\Display\DisplayPayload;
use App\Support\Locale;
use Database\Factories\DisplayFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Panneau LED physique piloté par un Raspberry Pi.
 *
 * Le token WebSocket est émis par {@see generateToken()} et n'est conservé
 * que sous forme de hash. {@see verifyToken()} compare le secret reçu.
 */
#[Fillable([
    'user_id',
    'name',
    'identifier',
    'locale',
    'width',
    'height',
    'brightness',
    'night_mode_enabled',
    'night_starts_at',
    'night_ends_at',
    'night_brightness',
    'transition_type',
    'transition_direction',
    'transition_duration_ms',
    'token_expires_at',
    'enabled',
    'last_seen_at',
    'client_version',
    'client_status',
    'client_status_at',
])]
#[Hidden(['token_hash'])]
class Display extends Model
{
    /** @use HasFactory<DisplayFactory> */
    use Audited, HasFactory;

    public const TOKEN_LENGTH = 40;

    public const TOKEN_PREFIX_LENGTH = 6;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'token_expires_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'width' => 'integer',
            'height' => 'integer',
            'brightness' => 'integer',
            'night_mode_enabled' => 'boolean',
            'night_brightness' => 'integer',
            'applied_brightness' => 'integer',
            'transition_duration_ms' => 'integer',
            'client_status' => 'array',
            'client_status_at' => 'datetime',
        ];
    }

    /**
     * @return list<string>
     */
    public function auditIgnoredAttributes(): array
    {
        // Kept up to date by the Raspberry, the WebSocket server and the alert broadcast, not by an administrator.
        return ['last_seen_at', 'client_version', 'client_status', 'client_status_at', 'applied_brightness', 'token_prefix', 'alert_id', 'alert_signature'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function displayPlaylists(): HasMany
    {
        return $this->hasMany(DisplayPlaylist::class);
    }

    public function frames(): HasMany
    {
        return $this->hasMany(DisplayFrame::class);
    }

    /**
     * The last error the Raspberry reported, if its report is recent (otherwise it is no news).
     *
     * @return array{message: string, at: string}|null
     */
    public function clientLastError(): ?array
    {
        return $this->hasRecentClientStatus() ? ($this->client_status['last_error'] ?? null) : null;
    }

    /**
     * A report is recent while the Raspberry keeps sending them (every minute): a few missed ones are tolerated.
     */
    public function hasRecentClientStatus(): bool
    {
        return $this->client_status_at !== null && $this->client_status_at->greaterThanOrEqualTo(now()->subMinutes(5));
    }

    public function stream(): HasOne
    {
        return $this->hasOne(DisplayStream::class);
    }

    /**
     * The last image sent to the panel: what it shows until the next one, unless it was cleared.
     */
    public function latestHistory(): HasOne
    {
        return $this->hasOne(DisplayHistory::class)->latestOfMany();
    }

    /**
     * The last image of the panel's own content: an alert shows on top of it and is not part of it once resolved.
     * While an alert is active, the alert itself is what the panel shows.
     */
    public function shownHistory(): ?DisplayHistory
    {
        $latest = $this->latestHistory;

        if ($latest === null || $this->alert_id !== null || $latest->mode !== DisplayPayload::Alert) {
            return $latest;
        }

        return $this->hasMany(DisplayHistory::class)->where('mode', '!=', DisplayPayload::Alert)->latest('id')->first();
    }

    /**
     * A panel is online while it keeps answering the WebSocket pings (a few intervals of tolerance).
     */
    public static function onlineThreshold(): Carbon
    {
        return now()->subSeconds(max(1, (int) config('display.websocket.ping_interval', 30)) * 3);
    }

    /**
     * @param  Builder<Display>  $query
     */
    #[Scope]
    protected function online(Builder $query): void
    {
        $query->where('enabled', true)->where('last_seen_at', '>=', self::onlineThreshold());
    }

    public function isOnline(): bool
    {
        return $this->enabled && $this->last_seen_at?->greaterThanOrEqualTo(self::onlineThreshold()) === true;
    }

    public function statusLabel(): string
    {
        return match (true) {
            ! $this->enabled => __('Désactivé'),
            $this->isOnline() => __('En ligne'),
            default => __('Hors ligne'),
        };
    }

    public function statusColor(): string
    {
        return match (true) {
            ! $this->enabled => 'gray',
            $this->isOnline() => 'success',
            default => 'danger',
        };
    }

    /**
     * The language of the texts drawn on this panel: the chosen one, the default until then.
     */
    public function effectiveLocale(): string
    {
        return Locale::resolve($this->locale);
    }

    /**
     * The brightness the panel should have now: its setting, or the night one inside the night window.
     */
    public function effectiveBrightness(?Carbon $at = null): int
    {
        return $this->isInNightWindow($at) ? (int) $this->night_brightness : (int) $this->brightness;
    }

    /**
     * Whether the night mode is on and the time falls in its window, which may cross midnight.
     */
    public function isInNightWindow(?Carbon $at = null): bool
    {
        if (! $this->night_mode_enabled) {
            return false;
        }

        $start = self::minutesOfDay($this->night_starts_at);
        $end = self::minutesOfDay($this->night_ends_at);

        if ($start === null || $end === null || $start === $end) {
            return false;
        }

        $local = ($at ?? now())->copy()->timezone(config('app.display_timezone'));
        $minutes = $local->hour * 60 + $local->minute;

        return $start < $end
            ? $minutes >= $start && $minutes < $end
            : $minutes >= $start || $minutes < $end;
    }

    public function nightModeLabel(): string
    {
        if (! $this->night_mode_enabled || $this->night_starts_at === null || $this->night_ends_at === null) {
            return __('Désactivé');
        }

        $level = (int) $this->night_brightness === 0 ? __('éteint') : "{$this->night_brightness} %";

        return "{$this->night_starts_at} → {$this->night_ends_at} ({$level})";
    }

    private static function minutesOfDay(?string $time): ?int
    {
        if ($time === null || ! preg_match('/^(\d{1,2}):(\d{2})/', $time, $parts)) {
            return null;
        }

        return ((int) $parts[1]) * 60 + (int) $parts[2];
    }

    public function formattedDimensions(): string
    {
        return "{$this->width} × {$this->height}";
    }

    public function lastSeenLabel(): string
    {
        return $this->last_seen_at?->timezone(config('app.display_timezone'))->format(Locale::localizeDate('d/m/Y H:i'))
            ?? __('Jamais connecté');
    }

    public function generateToken(): string
    {
        $plainText = Str::random(self::TOKEN_LENGTH);

        $this->forceFill([
            'token_hash' => hash('sha256', $plainText),
            'token_prefix' => substr($plainText, 0, self::TOKEN_PREFIX_LENGTH),
            'token_expires_at' => $this->defaultTokenExpiry(),
        ])->save();

        return $plainText;
    }

    /**
     * The start of the token followed by stars, to tell several tokens apart without exposing any.
     */
    public function maskedToken(): ?string
    {
        return $this->token_prefix === null ? null : $this->token_prefix.str_repeat('*', self::TOKEN_LENGTH - self::TOKEN_PREFIX_LENGTH);
    }

    private function defaultTokenExpiry(): ?Carbon
    {
        $days = (int) config('display.token_lifetime_days', 0);

        return $days > 0 ? now()->addDays($days) : null;
    }

    public function tokenHasExpired(): bool
    {
        return $this->token_expires_at !== null && $this->token_expires_at->lessThanOrEqualTo(now());
    }

    public function verifyToken(string $plainText): bool
    {
        if ($this->tokenHasExpired()) {
            return false;
        }

        $known = $this->token_hash;
        $given = hash('sha256', $plainText);

        if (! is_string($known) || strlen($known) !== strlen($given)) {
            return false;
        }

        return hash_equals($known, $given);
    }
}
