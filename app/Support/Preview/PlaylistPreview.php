<?php

namespace App\Support\Preview;

use App\Models\Playlist;
use App\Models\PlaylistItem;
use Carbon\CarbonInterface;

/**
 * Builds the ordered succession of a playlist from the existing panel preview.
 */
final class PlaylistPreview
{
    public function __construct(private PanelPreview $preview) {}

    /**
     * @return list<PlaylistFrame>
     */
    public function frames(Playlist $playlist, ?CarbonInterface $at = null): array
    {
        $playlist->load(['items.content.elements']);

        return $playlist->items
            ->map(fn (PlaylistItem $item): PlaylistFrame => $this->frame($item, $at))
            ->all();
    }

    public function frame(PlaylistItem $item, ?CarbonInterface $at = null): PlaylistFrame
    {
        $item->loadMissing('content.elements');

        $content = $item->content;
        $buffer = $content === null
            ? PixelBuffer::blank()
            : $this->preview->renderContent($content, $at);

        return new PlaylistFrame(
            order: $item->order,
            contentName: $content->name ?? 'Contenu indisponible',
            durationSeconds: $item->duration_seconds,
            displayMode: (string) $item->display_mode,
            direction: $item->direction,
            transitionDurationMs: $item->transition_duration_ms,
            enabled: $item->enabled,
            buffer: $buffer,
        );
    }
}
