<?php

namespace App\Filament\Pages\Auth;

use App\Support\Audit\AuditLogger;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * The admin sign-in, with a lockout per account on top of Filament's limit per address.
 *
 * Filament only slows down one address (5 attempts a minute), so a password can still be guessed from many
 * addresses at once. After {@see MaxFailures} failed sign-ins for the same e-mail within {@see Window} seconds,
 * that account refuses every attempt, even with the right password, until the window has passed. The lockout
 * applies to any e-mail typed, existing or not, so it does not reveal which accounts exist.
 */
class Login extends BaseLogin
{
    public const MaxFailures = 10;

    public const Window = 900;

    public function authenticate(): ?LoginResponse
    {
        $key = self::lockoutKey((string) ($this->data['email'] ?? ''));

        if (RateLimiter::tooManyAttempts($key, self::MaxFailures)) {
            Log::warning('Admin sign-in refused: account locked after repeated failures', ['ip' => request()->ip()]);

            // One entry per lockout rather than one per refused attempt.
            if (RateLimiter::attempt(self::lockoutKey((string) ($this->data['email'] ?? '')).':logged', 1, fn () => true, self::Window)) {
                AuditLogger::record('auth.locked', null, null, mb_substr((string) ($this->data['email'] ?? ''), 0, 250));
            }

            throw ValidationException::withMessages([
                'data.email' => __('Trop de tentatives de connexion échouées pour ce compte. Réessayez dans :minutes minute(s) ou utilisez « Mot de passe oublié ».', ['minutes' => ceil(RateLimiter::availableIn($key) / 60)]),
            ]);
        }

        return parent::authenticate();
    }

    public static function lockoutKey(string $email): string
    {
        return 'admin-login-failures:'.sha1(mb_strtolower(trim($email)));
    }
}
