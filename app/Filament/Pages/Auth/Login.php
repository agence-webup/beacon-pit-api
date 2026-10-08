<?php

namespace App\Filament\Pages\Auth;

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

            throw ValidationException::withMessages([
                'data.email' => 'Trop de tentatives de connexion échouées pour ce compte. Réessayez dans '.ceil(RateLimiter::availableIn($key) / 60).' minute(s) ou utilisez « Mot de passe oublié ».',
            ]);
        }

        return parent::authenticate();
    }

    public static function lockoutKey(string $email): string
    {
        return 'admin-login-failures:'.sha1(mb_strtolower(trim($email)));
    }
}
