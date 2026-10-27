<?php

namespace App\Support\Audit;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\Locale;
use App\Support\PlaylistDirection;
use App\Support\SenderAbility;
use App\Support\SenderType;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

/**
 * Puts an audit entry in words: the fields under the labels of the forms, the values as the admin shows them
 * (dates in the display timezone, names instead of ids, choices instead of their keys, units).
 *
 * The log itself keeps the raw values; this only changes how they read.
 */
final class AuditPresenter
{
    /**
     * Labels of the fields, per subject type, as in the forms.
     *
     * @return array<string, array<string, string>>
     */
    private static function fields(): array
    {
        return [
            'user' => [
                'name' => __('Nom'),
                'email' => __('E-mail'),
                'password' => __('Mot de passe'),
                'is_admin' => __('Administrateur'),
                'is_active' => __('Compte actif'),
                'email_verified_at' => __('E-mail vérifié le'),
                'app_authentication_secret' => __('Double authentification'),
                'app_authentication_recovery_codes' => __('Codes de secours'),
            ],
            'sender' => [
                'name' => __('Nom'),
                'identifier' => __('Identifiant'),
                'type' => __('Type'),
                'abilities' => __('Droits'),
                'allowed_ips' => __('Adresses IP autorisées'),
                'enabled' => __('Activé'),
                'token_hash' => __('Clé'),
                'previous_token_hash' => __('Clé précédente'),
                'token_expires_at' => __('Expiration de la clé'),
            ],
            'display' => [
                'user_id' => __('Créé par'),
                'name' => __('Nom'),
                'identifier' => __('Identifiant'),
                'width' => __('Largeur'),
                'height' => __('Hauteur'),
                'brightness' => __('Luminosité'),
                'night_mode_enabled' => __('Mode nuit'),
                'night_starts_at' => __('Début de la nuit'),
                'night_ends_at' => __('Fin de la nuit'),
                'night_brightness' => __('Luminosité la nuit'),
                'transition_type' => __('Transition'),
                'transition_direction' => __('Direction de la transition'),
                'transition_duration_ms' => __('Durée de la transition'),
                'token_hash' => __('Clé du Raspberry'),
                'token_expires_at' => __('Expiration de la clé'),
                'enabled' => __('Activé'),
            ],
            'setting' => [
                'key' => __('Réglage'),
                'value' => __('Valeur'),
            ],
        ];
    }

    /**
     * Labels of the settings, as on the Configuration page.
     *
     * @return array<string, string>
     */
    private static function settings(): array
    {
        return [
            'transition.type' => __('Transition par défaut'),
            'transition.direction' => __('Direction de la transition par défaut'),
            'transition.duration_ms' => __('Durée de la transition par défaut'),
            'blink.on_ms' => __('Clignotement des alertes : allumé'),
            'blink.off_ms' => __('Clignotement des alertes : éteint'),
            'domotics.fresh_minutes' => __('Validité d’une mesure domotique'),
            'live_modules.refresh_seconds' => __('Rafraîchissement des modules Commandes et Domotique'),
            'history.retention_days' => __('Conservation de l’historique des affichages'),
            'events.retention_days' => __('Conservation du journal des diffusions'),
            'orders.retention_days' => __('Conservation des commandes reçues'),
            'alerts.retention_days' => __('Conservation des alertes résolues'),
        ];
    }

    /** Fields holding a yes or no. */
    private const Booleans = ['is_admin', 'is_active', 'enabled', 'night_mode_enabled'];

    /** Fields whose secret is never written, only that it changed. */
    private const Secrets = ['password', 'token_hash', 'previous_token_hash', 'app_authentication_secret', 'app_authentication_recovery_codes'];

    /**
     * What the entry is about: a setting under its name, anything else as it was recorded.
     */
    public static function subject(AuditLog $log): string
    {
        if ($log->subject_type === 'setting' || $log->event === 'settings.reset') {
            return collect(explode(', ', (string) $log->subject_label))
                ->filter()
                ->map(fn (string $key): string => self::settings()[$key] ?? $key)
                ->implode(', ');
        }

        return (string) $log->subject_label;
    }

    public static function field(AuditLog $log, string $field): string
    {
        if ($log->event === 'settings.reset') {
            return self::settings()[$field] ?? $field;
        }

        return self::fields()[$log->subject_type][$field] ?? Str::ucfirst(str_replace('_', ' ', $field));
    }

    /**
     * The field labels of a change, "Nom, Luminosité", for the list.
     */
    public static function summary(AuditLog $log): string
    {
        $fields = array_keys($log->changes ?? []);

        return $fields === [] ? '—' : implode(', ', array_map(fn (string $field): string => self::field($log, $field), $fields));
    }

    public static function value(AuditLog $log, string $field, mixed $value): string
    {
        if ($value === AuditLogger::Redacted || in_array($field, self::Secrets, true)) {
            return $value === null ? '—' : __('modifié (valeur secrète, jamais enregistrée)');
        }

        if ($value === null || $value === '' || $value === []) {
            return '—';
        }

        // A setting's value reads according to the setting; a reset lists them by key.
        $setting = match (true) {
            $log->event === 'settings.reset' => $field,
            $log->subject_type === 'setting' && $field === 'value' => (string) $log->subject_label,
            default => null,
        };

        if ($setting !== null) {
            return self::settingValue($setting, $value);
        }

        if ($field === 'key' && $log->subject_type === 'setting') {
            return self::settings()[$value] ?? (string) $value;
        }

        if (in_array($field, self::Booleans, true) || is_bool($value)) {
            return $value ? __('Oui') : __('Non');
        }

        return match ($field) {
            'user_id' => User::query()->find($value)?->name ?? __('Utilisateur n° :id', ['id' => $value]),
            'type' => SenderType::labels()[$value] ?? (string) $value,
            'abilities' => implode(', ', array_map(fn (mixed $ability): string => SenderAbility::labels()[$ability] ?? (string) $ability, (array) $value)),
            'transition_type' => self::transition((string) $value),
            'transition_direction' => PlaylistDirection::label((string) $value),
            'brightness', 'night_brightness' => "{$value} %",
            'width', 'height' => "{$value} px",
            'transition_duration_ms' => "{$value} ms",
            default => self::plain($value),
        };
    }

    /**
     * "Chrome 155 sur macOS" out of a user agent; the full string stays available next to it.
     */
    public static function browser(?string $userAgent): ?string
    {
        if (blank($userAgent)) {
            return null;
        }

        $browser = match (true) {
            (bool) preg_match('~Edg/(\d+)~', $userAgent, $match) => 'Edge '.$match[1],
            (bool) preg_match('~Firefox/(\d+)~', $userAgent, $match) => 'Firefox '.$match[1],
            (bool) preg_match('~Chrome/(\d+)~', $userAgent, $match) => 'Chrome '.$match[1],
            (bool) preg_match('~Version/(\d+).*Safari/~', $userAgent, $match) => 'Safari '.$match[1],
            default => null,
        };

        $system = match (true) {
            str_contains($userAgent, 'iPhone') || str_contains($userAgent, 'iPad') => 'iOS',
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'Mac OS X') => 'macOS',
            str_contains($userAgent, 'Windows') => 'Windows',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => null,
        };

        return match (true) {
            $browser !== null && $system !== null => __(':browser sur :system', ['browser' => $browser, 'system' => $system]),
            default => $browser ?? $system,
        };
    }

    private static function settingValue(string $key, mixed $value): string
    {
        return match (true) {
            $key === 'transition.type' => self::transition((string) $value),
            $key === 'transition.direction' => PlaylistDirection::label((string) $value),
            str_ends_with($key, '_ms') => "{$value} ms",
            str_ends_with($key, '_seconds') => "{$value} s",
            str_ends_with($key, '_minutes') => "{$value} min",
            str_ends_with($key, '_days') => __(':value jours', ['value' => $value]),
            default => self::plain($value),
        };
    }

    private static function transition(string $type): string
    {
        return match ($type) {
            'fade' => __('Fondu'),
            'slide' => __('Glissement'),
            'none' => __('Aucune'),
            default => $type,
        };
    }

    /**
     * A list joined with commas, a recorded date in the display timezone, anything else as text.
     */
    private static function plain(mixed $value): string
    {
        if (is_array($value)) {
            return implode(', ', array_map(fn (mixed $item): string => is_scalar($item) ? (string) $item : json_encode($item, JSON_UNESCAPED_UNICODE), $value));
        }

        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/', $value)) {
            try {
                return Carbon::parse($value)->timezone(config('app.display_timezone'))->format(Locale::localizeDate('d/m/Y H:i'));
            } catch (Throwable) {
                return $value;
            }
        }

        return (string) $value;
    }
}
