<?php

namespace App\Support\Preview;

use App\Support\PlaylistDirection;
use App\Support\PlaylistDisplayMode;

/**
 * One step of a playlist, with the 64×32 frame {@see PanelPreview} already rasterized.
 *
 * Fade and slide stay labels (the node plays them): the image is the same static scene the content preview draws.
 */
final readonly class PlaylistFrame
{
    public function __construct(
        public int $order,
        public string $contentName,
        public int $durationSeconds,
        public string $displayMode,
        public ?string $direction,
        public ?int $transitionDurationMs,
        public bool $enabled,
        public PixelBuffer $buffer,
    ) {}

    public function displayModeLabel(): string
    {
        return PlaylistDisplayMode::label($this->displayMode);
    }

    public function directionLabel(): string
    {
        return PlaylistDirection::label($this->direction);
    }

    public function svg(int $scale = 3): string
    {
        return $this->buffer->toSvg(Panel::Width * $scale, Panel::Height * $scale);
    }
}
