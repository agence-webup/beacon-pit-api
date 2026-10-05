<?php

namespace App\Support\Display;

use App\Models\Alert;
use App\Models\Content;
use App\Support\ContentType;
use App\Support\Settings\Settings;

/**
 * The optional `blink` of a display message: the node shows the image for `on_ms`, then goes dark for
 * `off_ms`, and repeats until another message arrives. Only alerts blink.
 */
final class DisplayBlink
{
    public const Static = 'static';

    public const Blink = 'blink';

    /**
     * @return array{on_ms: int, off_ms: int}
     */
    public static function default(): array
    {
        return ['on_ms' => (int) Settings::get('blink.on_ms'), 'off_ms' => (int) Settings::get('blink.off_ms')];
    }

    /**
     * Blinking of an Alert module content, when its behavior says so.
     *
     * @return array{on_ms: int, off_ms: int}|null
     */
    public static function forContent(Content $content): ?array
    {
        $settings = $content->moduleSettings();

        if ($settings === null || $settings->module !== ContentType::Alert) {
            return null;
        }

        return ($settings->parameters['behavior'] ?? null) === self::Blink ? self::default() : null;
    }

    /**
     * Blinking of an alert raised by a sender: its own choice, else only a critical one blinks.
     *
     * @return array{on_ms: int, off_ms: int}|null
     */
    public static function forAlert(Alert $alert): ?array
    {
        return $alert->effectiveBehavior() === self::Blink ? self::default() : null;
    }
}
