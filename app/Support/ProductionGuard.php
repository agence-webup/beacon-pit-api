<?php

namespace App\Support;

use RuntimeException;

/**
 * Refuses to serve web requests in production with a configuration meant for development.
 *
 * A debug page leaks the environment, a session cookie without the Secure flag travels over plain HTTP, and the
 * default database password is public. Failing loudly at boot is safer than running quietly in that state.
 */
final class ProductionGuard
{
    /**
     * @return list<string> What is wrong with the current configuration, in plain words.
     */
    public static function problems(): array
    {
        $problems = [];

        if (config('app.debug') === true) {
            $problems[] = 'APP_DEBUG must be false.';
        }

        if (! str_starts_with((string) config('app.url'), 'https://')) {
            $problems[] = 'APP_URL must start with https://.';
        }

        if (config('session.secure') !== true) {
            $problems[] = 'SESSION_SECURE_COOKIE must be true.';
        }

        // The two-factor authentication is switched off by default (ADMIN_MFA_ENABLED): once it is on, it must be required.
        if (config('auth.admin_mfa_enabled') === true && config('auth.admin_mfa_required') !== true) {
            $problems[] = 'ADMIN_MFA_REQUIRED must be true.';
        }

        if (config('session.encrypt') !== true) {
            $problems[] = 'SESSION_ENCRYPT must be true.';
        }

        // Every log channel takes its level from LOG_LEVEL.
        if (config('logging.channels.single.level') === 'debug') {
            $problems[] = 'LOG_LEVEL must not be debug.';
        }

        $databasePassword = config('database.connections.'.config('database.default').'.password');

        if (in_array(config('database.default'), ['mysql', 'mariadb', 'pgsql'], true)
            && (! is_string($databasePassword) || in_array($databasePassword, ['', 'password', 'secret', 'root'], true))) {
            $problems[] = 'DB_PASSWORD must be set to a strong, non-default password.';
        }

        return $problems;
    }

    public static function assertSafe(): void
    {
        $problems = self::problems();

        if ($problems !== []) {
            throw new RuntimeException("Unsafe production configuration (see .env.production.example):\n- ".implode("\n- ", $problems));
        }
    }
}
