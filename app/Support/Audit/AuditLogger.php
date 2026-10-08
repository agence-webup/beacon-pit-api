<?php

namespace App\Support\Audit;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Throwable;

/**
 * Appends entries to the audit log. Never lets a failure to write one break what the administrator was doing.
 */
final class AuditLogger
{
    /** What is written in place of a secret: the entry says the field changed, never to what. */
    public const Redacted = '***';

    /**
     * @param  array<string, mixed>|null  $changes
     */
    public static function record(string $event, ?Model $subject = null, ?array $changes = null, ?string $subjectLabel = null): void
    {
        try {
            $user = auth()->user();

            AuditLog::query()->create([
                'user_id' => $user?->getAuthIdentifier(),
                'actor' => self::actorLabel($user),
                'event' => $event,
                'subject_type' => $subject === null ? null : self::typeOf($subject),
                'subject_id' => $subject?->getKey(),
                'subject_label' => Str::limit($subjectLabel ?? ($subject === null ? '' : self::labelOf($subject)), 250, ''),
                'changes' => $changes === [] ? null : $changes,
                'ip_address' => app()->runningInConsole() ? null : request()->ip(),
                'user_agent' => app()->runningInConsole() ? null : Str::limit((string) request()->userAgent(), 250, ''),
                'created_at' => now(),
            ]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    public static function typeOf(Model $subject): string
    {
        return method_exists($subject, 'auditType') ? $subject->auditType() : Str::snake(class_basename($subject));
    }

    private static function labelOf(Model $subject): string
    {
        return method_exists($subject, 'auditLabel') ? $subject->auditLabel() : (string) $subject->getKey();
    }

    private static function actorLabel(mixed $user): string
    {
        if ($user === null) {
            return app()->runningInConsole() ? 'console' : 'système';
        }

        return trim(($user->name ?? '').' <'.($user->email ?? $user->getAuthIdentifier()).'>');
    }
}
