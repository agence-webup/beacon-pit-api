<?php

namespace App\Support\Display;

use App\Models\Content;
use App\Support\ContentType;
use App\Support\Preview\Panel;
use App\Support\Preview\PixelBuffer;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * One protocol v1 display message, the shape led-panel-node renders onto the matrix.
 */
final class DisplayPayload
{
    public const Display = 'DISPLAY';

    public const Alert = 'ALERT';

    /**
     * Protocol v1 requires a positive duration, and the node only treats it as informational.
     * A content with no end is announced with a full day.
     */
    public const InfiniteDuration = 86400;

    /**
     * @return array{type: string, protocol_version: int, id: string, mode: string, duration: int, name?: string, width: int, height: int, pixels: list<array{0: int, 1: int, 2: string}>}
     */
    public static function fromContent(Content $content, PixelBuffer $buffer, int $duration, ?string $id = null): array
    {
        return self::make($buffer, self::modeFor($content), $duration, $id, $content->name);
    }

    /**
     * @return array{type: string, protocol_version: int, id: string}
     */
    public static function clear(?string $id = null): array
    {
        return [
            'type' => 'clear',
            'protocol_version' => DisplayWebSocketSession::Version,
            'id' => $id ?? (string) Str::uuid(),
        ];
    }

    /**
     * @param  int  $brightness  A percentage, 0 switches the panel off.
     * @return array{type: string, protocol_version: int, id: string, brightness: int}
     */
    public static function brightness(int $brightness, ?string $id = null): array
    {
        if ($brightness < 0 || $brightness > 100) {
            throw new InvalidArgumentException('Display brightness must be between 0 and 100.');
        }

        return [
            'type' => 'brightness',
            'protocol_version' => DisplayWebSocketSession::Version,
            'id' => $id ?? (string) Str::uuid(),
            'brightness' => $brightness,
        ];
    }

    public static function modeFor(Content $content): string
    {
        return $content->content_type === ContentType::Alert ? self::Alert : self::Display;
    }

    /**
     * @param  string|null  $name  The content name, only used by the node to enrich its logs.
     * @return array{type: string, protocol_version: int, id: string, mode: string, duration: int, name?: string, width: int, height: int, pixels: list<array{0: int, 1: int, 2: string}>}
     */
    public static function make(PixelBuffer $buffer, string $mode, int $duration, ?string $id = null, ?string $name = null): array
    {
        if ($mode !== self::Display && $mode !== self::Alert) {
            throw new InvalidArgumentException('Display mode must be DISPLAY or ALERT.');
        }

        if ($duration < 1) {
            throw new InvalidArgumentException('Display duration must be a positive integer.');
        }

        if ($buffer->width !== Panel::Width || $buffer->height !== Panel::Height) {
            throw new InvalidArgumentException('Display frame must be '.Panel::Width.'×'.Panel::Height.'.');
        }

        $id ??= (string) Str::uuid();

        if ($id === '') {
            throw new InvalidArgumentException('Display frame id must not be empty.');
        }

        return [
            'type' => 'display',
            'protocol_version' => DisplayWebSocketSession::Version,
            'id' => $id,
            'mode' => $mode,
            'duration' => $duration,
            ...($name === null || $name === '' ? [] : ['name' => $name]),
            'width' => $buffer->width,
            'height' => $buffer->height,
            'pixels' => $buffer->litPixels(),
        ];
    }
}
