<?php

namespace App\Support\Settings;

use App\Models\Setting;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Schema;

/**
 * The settings of the Configuration page, with their defaults and bounds.
 *
 * A value never set comes from the config files (so the `.env` still works until someone changes it in
 * the admin). The WebSocket process lives for days: values are re-read every few seconds, never kept for good.
 */
final class Settings
{
    /** Seconds a read value is remembered, so a loop does not query the database on every call. */
    private const Memory = 3;

    /** @var array<string, mixed>|null */
    private static ?array $stored = null;

    private static int $storedAt = 0;

    /**
     * @return array<string, array{default: mixed, rules: list<mixed>}>
     */
    public static function definitions(): array
    {
        return [
            'transition.type' => ['default' => 'fade', 'rules' => ['required', 'in:fade,slide,none']],
            'transition.direction' => ['default' => 'left', 'rules' => ['required', 'in:left,right,up,down']],
            'transition.duration_ms' => ['default' => 400, 'rules' => ['required', 'integer', 'between:100,3000']],
            'blink.on_ms' => ['default' => 600, 'rules' => ['required', 'integer', 'between:100,5000']],
            'blink.off_ms' => ['default' => 400, 'rules' => ['required', 'integer', 'between:100,5000']],
            'domotics.fresh_minutes' => ['default' => (int) config('senders.domotics.fresh_minutes', 30), 'rules' => ['required', 'integer', 'between:1,1440']],
            'live_modules.refresh_seconds' => ['default' => (int) config('senders.live_modules_refresh_seconds', 30), 'rules' => ['required', 'integer', 'between:5,3600']],
            'history.retention_days' => ['default' => (int) config('display.history_retention_days', 90), 'rules' => ['required', 'integer', 'between:1,3650']],
            'events.retention_days' => ['default' => (int) config('display.event_retention_days', 30), 'rules' => ['required', 'integer', 'between:1,3650']],
            'orders.retention_days' => ['default' => (int) config('senders.order_retention_days', 365), 'rules' => ['required', 'integer', 'between:1,3650']],
            'alerts.retention_days' => ['default' => (int) config('senders.alert_retention_days', 90), 'rules' => ['required', 'integer', 'between:1,3650']],
        ];
    }

    public static function get(string $key): mixed
    {
        $definitions = self::definitions();

        if (! isset($definitions[$key])) {
            throw new \InvalidArgumentException("Unknown setting [{$key}].");
        }

        return self::stored()[$key] ?? $definitions[$key]['default'];
    }

    /**
     * @param  array<string, mixed>  $values  Only known keys are written; others are ignored.
     */
    public static function set(array $values): void
    {
        $definitions = self::definitions();

        foreach ($values as $key => $value) {
            if (isset($definitions[$key])) {
                Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
            }
        }

        self::forget();
    }

    /**
     * Back to the default of every key (or of the given ones).
     *
     * @param  list<string>|null  $keys
     */
    public static function reset(?array $keys = null): void
    {
        $query = Setting::query()->when($keys !== null, fn ($query) => $query->whereIn('key', $keys));
        $removed = $query->pluck('value', 'key')->all();

        $query->delete();

        if ($removed !== []) {
            AuditLogger::record('settings.reset', null, array_map(fn ($value): array => [$value, null], $removed), implode(', ', array_keys($removed)));
        }

        self::forget();
    }

    public static function forget(): void
    {
        self::$stored = null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function stored(): array
    {
        if (self::$stored !== null && time() - self::$storedAt < self::Memory) {
            return self::$stored;
        }

        self::$storedAt = time();

        // Before the first migration there is no table yet (fresh install, artisan commands).
        return self::$stored = Schema::hasTable('settings') ? Setting::query()->pluck('value', 'key')->all() : [];
    }
}
