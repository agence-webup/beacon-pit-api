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
     * @return array{type: string, protocol_version: int, id: string, mode: string, duration: int, width: int, height: int, pixels: list<array{0: int, 1: int, 2: string}>}
     */
    public static function fromContent(Content $content, PixelBuffer $buffer, int $duration, ?string $id = null): array
    {
        return self::make($buffer, self::modeFor($content), $duration, $id);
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

    public static function modeFor(Content $content): string
    {
        return $content->content_type === ContentType::Alert ? self::Alert : self::Display;
    }

    /**
     * @return array{type: string, protocol_version: int, id: string, mode: string, duration: int, width: int, height: int, pixels: list<array{0: int, 1: int, 2: string}>}
     */
    public static function make(PixelBuffer $buffer, string $mode, int $duration, ?string $id = null): array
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
            'width' => $buffer->width,
            'height' => $buffer->height,
            'pixels' => $buffer->litPixels(),
        ];
    }
}
