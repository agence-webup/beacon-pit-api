<?php

namespace App\Models;

use App\Support\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * One thing somebody did in the admin. Written by {@see AuditLogger} and never changed:
 * the only way an entry goes away is the daily prune.
 */
#[Fillable(['user_id', 'actor', 'event', 'subject_type', 'subject_id', 'subject_label', 'changes', 'ip_address', 'user_agent', 'created_at'])]
class AuditLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['changes' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log entries cannot be modified.'));
        static::deleting(fn () => throw new LogicException('Audit log entries cannot be deleted.'));
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        $days = max(1, (int) config('audit.retention_days', 365));

        return static::query()->where('created_at', '<', now()->subDays($days));
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'auth.login' => __('Connexion'),
            'auth.login_failed' => __('Connexion échouée'),
            'auth.locked' => __('Compte verrouillé'),
            'auth.logout' => __('Déconnexion'),
            'auth.password_reset' => __('Mot de passe réinitialisé (lien)'),
            'user.created' => __('Utilisateur créé'),
            'user.updated' => __('Utilisateur modifié'),
            'user.deleted' => __('Utilisateur supprimé'),
            'user.password_changed' => __('Mot de passe modifié'),
            'user.two_factor_enabled' => __('2FA activée'),
            'user.two_factor_disabled' => __('2FA désactivée'),
            'sender.created' => __('Émetteur créé'),
            'sender.updated' => __('Émetteur modifié'),
            'sender.deleted' => __('Émetteur supprimé'),
            'sender.token_generated' => __('Clé d’émetteur générée'),
            'display.created' => __('Panneau créé'),
            'display.updated' => __('Panneau modifié'),
            'display.deleted' => __('Panneau supprimé'),
            'display.token_generated' => __('Clé de panneau générée'),
            'setting.created' => __('Configuration modifiée'),
            'setting.updated' => __('Configuration modifiée'),
            'setting.deleted' => __('Configuration rétablie'),
            'settings.reset' => __('Configuration réinitialisée'),
        ];
    }

    public static function label(string $event): string
    {
        return self::labels()[$event] ?? $event;
    }

    /**
     * Red for what weakens or removes access, orange for keys and sign-in problems, grey otherwise.
     */
    public static function color(string $event): string
    {
        return match (true) {
            str_ends_with($event, '.deleted'), $event === 'user.two_factor_disabled', $event === 'auth.locked' => 'danger',
            str_contains($event, 'token_generated'), $event === 'auth.login_failed', $event === 'user.password_changed', $event === 'auth.password_reset' => 'warning',
            $event === 'user.created', $event === 'sender.created', $event === 'display.created', $event === 'user.two_factor_enabled' => 'success',
            default => 'gray',
        };
    }
}
