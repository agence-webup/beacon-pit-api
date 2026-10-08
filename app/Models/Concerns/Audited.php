<?php

namespace App\Models\Concerns;

use App\Support\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes an audit entry when the model is created, changed or deleted, with the fields that changed.
 *
 * Secrets (everything the model hides: password, token hashes, authenticator secret…) are recorded as changed
 * but never with their value. Attributes the app itself keeps up to date (last seen, status reports…) are not
 * administrator actions: list them in `auditIgnoredAttributes()` so they do not fill the log.
 *
 * @mixin Model
 */
trait Audited
{
    protected static function bootAudited(): void
    {
        static::created(fn (Model $model) => AuditLogger::record(
            $model->auditType().'.created',
            $model,
            $model->auditAttributes($model->getAttributes()),
        ));

        static::updated(function (Model $model): void {
            $changes = $model->auditChanges();

            if ($changes !== []) {
                AuditLogger::record($model->auditEventForUpdate($changes), $model, $changes);
            }
        });

        static::deleted(fn (Model $model) => AuditLogger::record($model->auditType().'.deleted', $model));
    }

    /**
     * The word that starts the event names (`user` gives `user.created`).
     */
    public function auditType(): string
    {
        return str(class_basename($this))->snake()->toString();
    }

    /**
     * What identifies the record to a person reading the log.
     */
    public function auditLabel(): string
    {
        foreach (['name', 'email', 'identifier', 'key'] as $attribute) {
            if (filled($this->getAttribute($attribute))) {
                return (string) $this->getAttribute($attribute);
            }
        }

        return (string) $this->getKey();
    }

    /**
     * @return list<string>
     */
    public function auditIgnoredAttributes(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    protected function auditAlwaysIgnored(): array
    {
        return ['id', 'created_at', 'updated_at'];
    }

    /**
     * @return array<string, array{0: mixed, 1: mixed}> Field => [before, after], secrets redacted.
     */
    public function auditChanges(): array
    {
        $ignored = [...$this->auditAlwaysIgnored(), ...$this->auditIgnoredAttributes()];
        $changes = [];

        foreach ($this->getChanges() as $attribute => $after) {
            if (in_array($attribute, $ignored, true)) {
                continue;
            }

            $changes[$attribute] = $this->isAuditSecret($attribute)
                ? [AuditLogger::Redacted, AuditLogger::Redacted]
                : [$this->getOriginal($attribute), $this->getAttribute($attribute)];
        }

        return $changes;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    protected function auditAttributes(array $attributes): array
    {
        $ignored = [...$this->auditAlwaysIgnored(), ...$this->auditIgnoredAttributes()];
        $result = [];

        foreach ($attributes as $attribute => $value) {
            if (in_array($attribute, $ignored, true) || $value === null) {
                continue;
            }

            $result[$attribute] = $this->isAuditSecret($attribute) ? AuditLogger::Redacted : $this->getAttribute($attribute);
        }

        return $result;
    }

    protected function isAuditSecret(string $attribute): bool
    {
        return in_array($attribute, $this->getHidden(), true);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    protected function auditEventForUpdate(array $changes): string
    {
        $type = $this->auditType();

        if (array_key_exists('token_hash', $changes)) {
            return $type.'.token_generated';
        }

        if (array_key_exists('app_authentication_secret', $changes)) {
            return $type.($this->getAttribute('app_authentication_secret') === null ? '.two_factor_disabled' : '.two_factor_enabled');
        }

        if (array_key_exists('password', $changes)) {
            return $type.'.password_changed';
        }

        return $type.'.updated';
    }
}
