<?php

namespace App\Models;

use App\Http\Middleware\EnsureAuthorizedSender;
use App\Support\SenderAbility;
use App\Support\SenderType;
use Database\Factories\AuthorizedSenderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * An external system allowed to push data to this app (a reseller site, the agency site, home automation…).
 *
 * Each sender has its own secret, sent as a Bearer token, and a list of abilities
 * ({@see SenderAbility}) naming the endpoints it may call. Only the sha256 hash of the secret is kept.
 */
#[Fillable(['name', 'identifier', 'type', 'abilities', 'enabled', 'last_used_at'])]
#[Hidden(['token_hash'])]
class AuthorizedSender extends Model
{
    /** @use HasFactory<AuthorizedSenderFactory> */
    use HasFactory;

    public const TOKEN_LENGTH = 52;

    public const TOKEN_PREFIX_LENGTH = 10;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'abilities' => 'array',
            'enabled' => 'boolean',
            'last_used_at' => 'datetime',
        ];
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

    public static function findByToken(string $plainText): ?self
    {
        return self::query()->where('token_hash', hash('sha256', $plainText))->first();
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
     */
    public function generateToken(): string
    {
        $plainText = 'lps_'.Str::random(self::TOKEN_LENGTH - 4);

        $this->forceFill([
            'token_hash' => hash('sha256', $plainText),
            'token_prefix' => substr($plainText, 0, self::TOKEN_PREFIX_LENGTH),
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
