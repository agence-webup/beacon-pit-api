<?php

namespace App\Support\Display;

use App\Models\Display;
use App\Models\DisplayEvent;
use Carbon\CarbonInterface;

/**
 * How long a panel was connected over a window, rebuilt from its connection events.
 *
 * The window is cut into equal buckets. A bucket holds the share of its known time the panel was connected
 * (0 to 1), or null when nothing is known: before the panel existed, or when it never connected at all.
 * The state before the first event of the window is the one the last earlier event left, else the opposite
 * of what that first event changed. A panel that stopped answering without a disconnection being logged (the
 * server restarted, say) counts as disconnected from its last activity on, as the dashboard status does.
 */
final class DisplayAvailability
{
    public function __construct(
        private readonly CarbonInterface $from,
        private readonly CarbonInterface $to,
        private readonly int $buckets,
    ) {}

    /**
     * @return array{uptime: float|null, buckets: list<float|null>}
     */
    public function for(Display $display): array
    {
        $from = $this->from->getTimestamp();
        $to = $this->to->getTimestamp();
        $known = max($from, (int) $display->created_at?->getTimestamp());

        $events = DisplayEvent::query()
            ->where('display_id', $display->id)
            ->whereIn('type', DisplayEvent::connection())
            ->where('created_at', '>=', $this->from)
            ->where('created_at', '<=', $this->to)
            ->orderBy('id')
            ->get(['type', 'created_at']);

        $state = $this->stateBefore($display, $events->first()?->type);
        $steps = $events->map(fn (DisplayEvent $event): array => [$event->created_at->getTimestamp(), $event->type === DisplayEvent::Connected])->all();

        $lastSeen = $display->last_seen_at?->getTimestamp();

        if ($lastSeen !== null && $lastSeen < $to - $this->silence()) {
            $steps[] = [$lastSeen, false];
        }

        $width = ($to - $from) / $this->buckets;
        $online = array_fill(0, $this->buckets, 0.0);
        $seen = array_fill(0, $this->buckets, 0.0);
        $cursor = $known;

        foreach ([...$steps, [$to, null]] as [$at, $next]) {
            $at = min($to, max($at, $cursor));

            if ($state !== null && $at > $cursor) {
                $this->spread($cursor, $at, $state, $from, $width, $online, $seen);
            }

            $cursor = $at;
            $state = $next ?? $state;
        }

        $buckets = [];

        foreach ($seen as $index => $time) {
            $buckets[] = $time > 0 ? round($online[$index] / $time, 4) : null;
        }

        $total = array_sum($seen);

        return ['uptime' => $total > 0 ? round(array_sum($online) / $total, 4) : null, 'buckets' => $buckets];
    }

    /**
     * How long a panel may stay silent before it counts as offline, in seconds ({@see Display::onlineThreshold()}).
     */
    private function silence(): int
    {
        return max(1, (int) config('display.websocket.ping_interval', 30)) * 3;
    }

    /**
     * Whether the panel was connected when the window opened; null when nothing tells.
     */
    private function stateBefore(Display $display, ?string $firstType): ?bool
    {
        $before = DisplayEvent::query()
            ->where('display_id', $display->id)
            ->whereIn('type', DisplayEvent::connection())
            ->where('created_at', '<', $this->from)
            ->orderByDesc('id')
            ->value('type');

        return match (true) {
            $before !== null => $before === DisplayEvent::Connected,
            $firstType !== null => $firstType === DisplayEvent::Disconnected,
            default => null,
        };
    }

    /**
     * Adds the span [start, end) to the buckets it covers.
     *
     * @param  array<int, float>  $online
     * @param  array<int, float>  $seen
     */
    private function spread(int $start, int $end, bool $connected, int $from, float $width, array &$online, array &$seen): void
    {
        $first = max(0, (int) floor(($start - $from) / $width));

        for ($index = $first; $index < $this->buckets; $index++) {
            $bucketStart = $from + $index * $width;
            $overlap = min($end, $bucketStart + $width) - max($start, $bucketStart);

            if ($bucketStart >= $end) {
                break;
            }

            if ($overlap > 0) {
                $seen[$index] += $overlap;
                $online[$index] += $connected ? $overlap : 0;
            }
        }
    }
}
