<?php

namespace App\Support\Display;

use App\Models\Content;
use App\Models\DisplayHistory;
use App\Support\ContentType;
use App\Support\Preview\Panel;
use App\Support\Preview\PixelBuffer;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * One protocol v1 display message, the shape beaconpit-node renders onto the matrix.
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
     * @param  array<string, mixed>|null  $transition  Ignored for an alert, which always appears at once.
     * @return array{type: string, protocol_version: int, id: string, mode: string, duration: int, name?: string, transition?: array<string, mixed>, width: int, height: int, pixels: list<array{0: int, 1: int, 2: string}>}
     */
    public static function fromContent(Content $content, PixelBuffer $buffer, int $duration, ?string $id = null, ?array $transition = null): array
    {
        $mode = self::modeFor($content);

        return self::make($buffer, $mode, $duration, $id, $content->name, $mode === self::Alert ? null : $transition, DisplayBlink::forContent($content));
    }

    /**
     * The message that shows a history entry again, with a new id: the same pixels, mode and name as when it was first sent.
     *
     * @param  array<string, mixed>|null  $transition  Ignored for an alert, which always appears at once.
     * @return array<string, mixed>
     */
    public static function fromHistory(DisplayHistory $entry, int $duration, ?array $transition = null): array
    {
        return self::make(
            $entry->snapshot->buffer(),
            $entry->mode,
            $duration,
            name: $entry->content_name,
            transition: $entry->mode === self::Alert ? null : $transition,
            blink: $entry->blink,
        );
    }

    /**
     * @param  array<string, mixed>|null  $transition
     * @return array{type: string, protocol_version: int, id: string, transition?: array<string, mixed>}
     */
    public static function clear(?string $id = null, ?array $transition = null): array
    {
        return [
            'type' => 'clear',
            'protocol_version' => DisplayWebSocketSession::Version,
            'id' => $id ?? (string) Str::uuid(),
            ...($transition === null ? [] : ['transition' => $transition]),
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
     * @param  array<string, mixed>|null  $transition  How the node moves from the current image to this one.
     * @param  array{on_ms: int, off_ms: int}|null  $blink  Makes the node alternate the image and a dark panel.
     * @return array{type: string, protocol_version: int, id: string, mode: string, duration: int, name?: string, transition?: array<string, mixed>, width: int, height: int, pixels: list<array{0: int, 1: int, 2: string}>}
     */
    public static function make(PixelBuffer $buffer, string $mode, int $duration, ?string $id = null, ?string $name = null, ?array $transition = null, ?array $blink = null): array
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
            ...($transition === null ? [] : ['transition' => $transition]),
            ...($blink === null ? [] : ['blink' => $blink]),
            'width' => $buffer->width,
            'height' => $buffer->height,
            'pixels' => $buffer->litPixels(),
        ];
    }
}
