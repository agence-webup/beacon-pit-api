<?php

namespace App\Support\Display;

use App\Models\Display;
use App\Models\DisplayEvent;

/**
 * Protocol v1 session for one Raspberry connection.
 *
 * The device speaks JSON text frames. This session authenticates the display
 * and keeps the socket alive. It records frame acknowledgements and node
 * errors. It does not choose or render panel content.
 */
final class DisplayWebSocketSession
{
    public const Version = 1;

    public const Unauthorized = 'Unauthorized';

    private ?Display $display = null;

    private ?string $tokenHash = null;

    /**
     * @param  array<string, mixed>  $message
     */
    public function receive(array $message): DisplayWebSocketReply
    {
        $type = $message['type'] ?? null;

        if (! is_string($type)) {
            return $this->display === null ? $this->unauthorized() : DisplayWebSocketReply::none();
        }

        if ($this->display === null) {
            return $type === 'hello' ? $this->hello($message) : $this->unauthorized();
        }

        return match ($type) {
            'pong' => $this->recordActivity($message),
            'display.ack' => $this->acknowledge($message),
            'ping' => $this->pong($message),
            'error' => $this->nodeError($message),
            'status' => $this->status($message),
            default => DisplayWebSocketReply::none(),
        };
    }

    public function isAuthenticated(): bool
    {
        return $this->display !== null;
    }

    public function display(): ?Display
    {
        return $this->display;
    }

    public function unauthorized(?string $reason = null): DisplayWebSocketReply
    {
        return DisplayWebSocketReply::messages([
            [
                'type' => 'error',
                'protocol_version' => self::Version,
                'message' => self::Unauthorized,
                ...($reason === null ? [] : ['reason' => $reason]),
            ],
        ], close: true);
    }

    /**
     * Why this authenticated panel may no longer stay connected, or null when it still may: the check of the
     * hello only holds for the moment it was made, while the panel can be disabled, deleted, expired or given
     * another token (regenerated) at any time.
     */
    public function revocationReason(): ?string
    {
        if ($this->display === null) {
            return null;
        }

        $current = Display::query()->find($this->display->id);

        return match (true) {
            $current === null => 'deleted',
            ! $current->enabled => 'disabled',
            $current->tokenHasExpired() => 'token_expired',
            $current->token_hash !== $this->tokenHash => 'token_replaced',
            default => null,
        };
    }

    /**
     * @return array{type: string, protocol_version: int}
     */
    public function applicationPing(): array
    {
        return [
            'type' => 'ping',
            'protocol_version' => self::Version,
        ];
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function hello(array $message): DisplayWebSocketReply
    {
        if (($message['protocol_version'] ?? null) !== self::Version) {
            return $this->unauthorized();
        }

        $identifier = $message['identifier'] ?? null;
        $token = $message['token'] ?? null;

        if (! is_string($identifier) || $identifier === '' || ! is_string($token) || $token === '') {
            return $this->unauthorized();
        }

        $display = Display::query()->where('identifier', $identifier)->first();

        if ($display === null || ! $display->enabled || ! $display->verifyToken($token)) {
            return $this->unauthorized();
        }

        $this->display = $display;
        $this->tokenHash = $display->token_hash;
        $this->touch();

        return DisplayWebSocketReply::messages([
            [
                'type' => 'hello.ack',
                'protocol_version' => self::Version,
                'display_id' => (int) $display->id,
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function acknowledge(array $message): DisplayWebSocketReply
    {
        if (! $this->currentProtocol($message)) {
            return DisplayWebSocketReply::none();
        }

        $id = $message['id'] ?? null;

        if (! is_string($id) || $id === '') {
            return DisplayWebSocketReply::none();
        }

        $this->touch();

        return DisplayWebSocketReply::none();
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function pong(array $message): DisplayWebSocketReply
    {
        if (! $this->currentProtocol($message)) {
            return DisplayWebSocketReply::none();
        }

        $this->touch();

        return DisplayWebSocketReply::messages([
            [
                'type' => 'pong',
                'protocol_version' => self::Version,
            ],
        ]);
    }

    /**
     * A node error means the panel refused a frame and kept the previous image.
     * The socket stays open.
     *
     * @param  array<string, mixed>  $message
     */
    private function nodeError(array $message): DisplayWebSocketReply
    {
        if (! $this->currentProtocol($message)) {
            return DisplayWebSocketReply::none();
        }

        $text = $message['message'] ?? null;

        if (! is_string($text) || $text === '') {
            return DisplayWebSocketReply::none();
        }

        $this->touch();

        return DisplayWebSocketReply::none();
    }

    /**
     * The Raspberry describes itself: software version, uptime, hardware, last error. Only what is expected is
     * kept, shortened; a new error also reaches the activity feed once.
     *
     * @param  array<string, mixed>  $message
     */
    private function status(array $message): DisplayWebSocketReply
    {
        if (! $this->currentProtocol($message) || $this->display === null) {
            return DisplayWebSocketReply::none();
        }

        $this->touch();

        $uptime = is_int($message['uptime_seconds'] ?? null) ? max(0, $message['uptime_seconds']) : null;
        $brightness = is_int($message['brightness'] ?? null) ? max(0, min(100, $message['brightness'])) : null;
        $error = $this->reportedError($message['last_error'] ?? null);
        $previous = $this->display->client_status['last_error']['at'] ?? null;

        $this->display->forceFill([
            'client_version' => $this->text($message['app_version'] ?? null, 32),
            'client_status' => [
                'node_version' => $this->text($message['node_version'] ?? null, 32),
                'uptime_seconds' => $uptime,
                'started_at' => $uptime === null ? null : now()->subSeconds($uptime)->toIso8601String(),
                'led_enabled' => is_bool($message['led_enabled'] ?? null) ? $message['led_enabled'] : null,
                'brightness' => $brightness,
                'last_error' => $error,
            ],
            'client_status_at' => now(),
        ])->save();

        if ($error !== null && $error['at'] !== $previous) {
            app(DisplayEventLog::class)->record((int) $this->display->id, DisplayEvent::Error, null, 'Raspberry : '.$error['message']);
        }

        return DisplayWebSocketReply::none();
    }

    /**
     * @return array{message: string, at: string}|null
     */
    private function reportedError(mixed $error): ?array
    {
        if (! is_array($error)) {
            return null;
        }

        $message = $this->text($error['message'] ?? null, 500);
        $at = $this->text($error['at'] ?? null, 40);

        return $message === null || $at === null ? null : ['message' => $message, 'at' => $at];
    }

    private function text(mixed $value, int $max): ?string
    {
        return is_string($value) && $value !== '' ? mb_substr($value, 0, $max) : null;
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function recordActivity(array $message): DisplayWebSocketReply
    {
        if (! $this->currentProtocol($message)) {
            return DisplayWebSocketReply::none();
        }

        $this->touch();

        return DisplayWebSocketReply::none();
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function currentProtocol(array $message): bool
    {
        return ($message['protocol_version'] ?? null) === self::Version;
    }

    private function touch(): void
    {
        $this->display?->forceFill([
            'last_seen_at' => now(),
        ])->save();
    }
}
