<?php

namespace App\Support\Display;

use App\Models\Display;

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

    public function unauthorized(): DisplayWebSocketReply
    {
        return DisplayWebSocketReply::messages([
            [
                'type' => 'error',
                'protocol_version' => self::Version,
                'message' => self::Unauthorized,
            ],
        ], close: true);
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
