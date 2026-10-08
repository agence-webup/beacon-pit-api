<?php

namespace App\Models;

use App\Http\Middleware\EnsureAuthorizedSender;
use App\Models\Concerns\Audited;
use App\Support\SenderAbility;
use App\Support\SenderType;
use Database\Factories\AuthorizedSenderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * An external system allowed to push data to this app (a reseller site, the agency site, home automation…).
 *
 * Each sender has its own secret, sent as a Bearer token, and a list of abilities
 * ({@see SenderAbility}) naming the endpoints it may call. Only the sha256 hash of the secret is kept.
 */
#[Fillable(['name', 'identifier', 'type', 'abilities', 'allowed_ips', 'enabled', 'last_used_at', 'token_expires_at'])]
#[Hidden(['token_hash', 'previous_token_hash'])]
class AuthorizedSender extends Model
{
    /** @use HasFactory<AuthorizedSenderFactory> */
    use Audited, HasFactory;

    public const TOKEN_LENGTH = 52;

    public const TOKEN_PREFIX_LENGTH = 10;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'abilities' => 'array',
            'allowed_ips' => 'array',
            'token_expires_at' => 'datetime',
            'previous_token_expires_at' => 'datetime',
            'enabled' => 'boolean',
            'last_used_at' => 'datetime',
        ];
    }

    public function auditType(): string
    {
        return 'sender';
    }

    /**
     * @return list<string>
     */
    public function auditIgnoredAttributes(): array
    {
        return ['last_used_at', 'token_prefix', 'previous_token_expires_at'];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class);
    }

    public function domoticsReadings(): HasMany
    {
        return $this->hasMany(DomoticsReading::class);
    }

    public function consumptionReadings(): HasMany
    {
        return $this->hasMany(ConsumptionReading::class);
    }

    /**
     * The sender authenticated by {@see EnsureAuthorizedSender} for this request.
     */
    public static function fromRequest(Request $request): self
    {
        $sender = $request->attributes->get('sender');

        assert($sender instanceof self);

        return $sender;
    }

    /**
     * The sender a key belongs to, when the key can be used now: the current key until it expires, or the key it
     * replaced during the rotation grace period. Neither disabled senders nor allowed addresses are checked here.
     */
    public static function findByToken(string $plainText): ?self
    {
        $hash = hash('sha256', $plainText);

        $sender = self::query()
            ->where('token_hash', $hash)
            ->orWhere(fn ($query) => $query->where('previous_token_hash', $hash)->where('previous_token_expires_at', '>', now()))
            ->first();

        if ($sender === null) {
            return null;
        }

        if (hash_equals($sender->token_hash, $hash)) {
            return $sender->tokenHasExpired() ? null : $sender;
        }

        return $sender;
    }

    public function tokenHasExpired(?Carbon $at = null): bool
    {
        return $this->token_expires_at !== null && $this->token_expires_at->lessThanOrEqualTo($at ?? now());
    }

    /**
     * Whether the key ends within the warning window (or already has).
     */
    public function tokenExpiresSoon(): bool
    {
        return $this->token_expires_at !== null
            && $this->token_expires_at->lessThanOrEqualTo(now()->addDays((int) config('senders.key_expiry_warning_days', 30)));
    }

    /**
     * Whether a request from this address is allowed. No list means any address.
     */
    public function allowsAddress(?string $ip): bool
    {
        $allowed = array_values(array_filter($this->allowed_ips ?? [], 'is_string'));

        if ($allowed === []) {
            return true;
        }

        return is_string($ip) && IpUtils::checkIp($ip, $allowed);
    }

    public function can(string $ability): bool
    {
        return in_array($ability, $this->abilities ?? [], true);
    }

    public function typeLabel(): string
    {
        return SenderType::labels()[$this->type] ?? $this->type;
    }

    /**
     * Issues a new secret, replacing the previous one. The plain text is returned once and never stored.
     *
     * The new key expires after `senders.key_lifetime_days`. With `$keepPreviousFor` (minutes) the replaced key keeps
     * working that long, to let the sender switch over; otherwise it stops at once.
     */
    public function generateToken(?int $keepPreviousFor = null): string
    {
        $plainText = 'lps_'.Str::random(self::TOKEN_LENGTH - 4);
        $lifetimeDays = (int) config('senders.key_lifetime_days', 365);
        $keepPrevious = $keepPreviousFor !== null && $keepPreviousFor > 0 && filled($this->token_hash);

        $this->forceFill([
            'previous_token_hash' => $keepPrevious ? $this->token_hash : null,
            'previous_token_expires_at' => $keepPrevious ? now()->addMinutes($keepPreviousFor) : null,
            'token_hash' => hash('sha256', $plainText),
            'token_prefix' => substr($plainText, 0, self::TOKEN_PREFIX_LENGTH),
            'token_expires_at' => $lifetimeDays > 0 ? now()->addDays($lifetimeDays) : null,
        ])->save();

        return $plainText;
    }

    /**
     * The start of the key followed by stars, to tell several keys apart without exposing any.
     */
    public function maskedToken(): ?string
    {
        return $this->token_prefix === null ? null : $this->token_prefix.str_repeat('*', self::TOKEN_LENGTH - self::TOKEN_PREFIX_LENGTH);
    }

    /**
     * Records a call, at most once a minute so a busy sender does not write on every request.
     */
    public function markUsed(): void
    {
        if ($this->last_used_at?->greaterThan(now()->subMinute())) {
            return;
        }

        self::query()->whereKey($this->getKey())->update(['last_used_at' => now()]);
    }
}
