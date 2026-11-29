<?php

namespace App\Support\Display;

use App\Models\Alert;
use App\Models\Display;
use App\Models\DisplayEvent;
use App\Models\DisplayHistory;
use App\Support\AlertLevel;
use App\Support\ContentType;
use App\Support\Locale;
use App\Support\Preview\ModulePreview;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Puts the active alerts raised by the senders on top of whatever the panels show.
 *
 * An alert wins over any content, manual send, playlist or replay, and appears at once. While one is
 * shown, the display's wanted state ({@see DisplayStream}) keeps being updated but nothing reaches the panel
 * ({@see DisplayFrameQueue}). When no alert is left active, the panel goes back to its normal display.
 *
 * Several alerts: the most severe wins, then the most recent. An alert targets the displays its sender
 * named, or every display when it named none ({@see Alert::targetsDisplay()}); each display picks the top
 * alert among those aimed at it.
 */
final class DisplayAlertOverlay
{
    public function __construct(
        private ModulePreview $modules,
        private DisplayFrameQueue $queue,
        private DisplayHistoryLog $history,
        private DisplayEventLog $events,
        private DisplayStreamRefresher $streams,
    ) {}

    /**
     * Bring every display in line with the active alerts.
     *
     * @return int Number of frames queued.
     */
    public function tick(?Carbon $at = null): int
    {
        $moment = $at ?? now();
        $alerts = Alert::query()->active()->with('displays:id')->get();

        // An alert deleted from the database takes `alert_id` with it (null on delete) but not the signature: a
        // display holding either one still shows an alert picture and must be brought back.
        $showingAlert = fn (Builder $query): Builder => $query->whereNotNull('alert_id')->orWhereNotNull('alert_signature');

        if ($alerts->isEmpty() && ! Display::query()->where($showingAlert)->exists()) {
            return 0;
        }

        $queued = 0;

        foreach (Display::query()->where('enabled', true)->orWhere($showingAlert)->get() as $display) {
            $top = $this->topAlert($alerts, $display);
            $queued += $top === null ? $this->restore($display, $moment) : $this->show($display, $top);
        }

        return $queued;
    }

    /**
     * Send the alert again to a panel that just (re)connected.
     *
     * @return bool Whether the panel is showing an alert (nothing else should be sent to it).
     */
    public function resend(int $displayId): bool
    {
        $display = Display::query()->find($displayId);
        $alert = $display?->alert_id === null ? null : Alert::query()->active()->find($display->alert_id);

        if ($display === null || $alert === null) {
            return false;
        }

        $this->push($display, $alert);

        return true;
    }

    private function show(Display $display, Alert $alert): int
    {
        if (! $display->enabled) {
            return 0;
        }

        $signature = $this->signature($alert);

        if ($display->alert_id === $alert->id && $display->alert_signature === $signature) {
            return 0;
        }

        $display->forceFill(['alert_id' => $alert->id, 'alert_signature' => $signature])->save();
        $entry = $this->push($display, $alert);
        // The journal keeps one language whoever triggers the push (an admin in English, the scheduler, the API).
        $level = Locale::using(Locale::default(), fn (): string => AlertLevel::labels()[$alert->level] ?? $alert->level);
        $this->events->record($display->id, DisplayEvent::Alert, $alert->title, $level, $entry);

        return 1;
    }

    private function restore(Display $display, Carbon $moment): int
    {
        if ($display->alert_id === null && $display->alert_signature === null) {
            return 0;
        }

        $display->forceFill(['alert_id' => null, 'alert_signature' => null])->save();
        $this->events->record($display->id, DisplayEvent::Restored, null, 'Fin de l’alerte');

        return $this->streams->restoreAfterAlert($display->id, $moment);
    }

    private function push(Display $display, Alert $alert): ?DisplayHistory
    {
        $payload = Locale::using($display->effectiveLocale(), fn (): array => DisplayPayload::make(
            $this->modules->render(ContentType::Alert, ['message' => $alert->title, 'level' => $alert->level]),
            DisplayPayload::Alert,
            DisplayPayload::InfiniteDuration,
            name: $alert->title,
            blink: DisplayBlink::forAlert($alert),
        ));

        $this->queue->push($display->id, $payload, replacePending: true, alertOverlay: true);

        return $this->history->record($display->id, $payload, DisplayHistory::Alert);
    }

    /**
     * What the panel shows of an alert: an alert posted again with the same level, title and behavior is the same
     * picture, so it must not start the blinking, the journal entry and the history entry over.
     */
    private function signature(Alert $alert): string
    {
        return $alert->id.'@'.sha1(implode('|', [$alert->level, $alert->title, $alert->effectiveBehavior()]));
    }

    /**
     * @param  Collection<int, Alert>  $alerts  Active alerts, with their `displays` loaded.
     */
    private function topAlert(Collection $alerts, Display $display): ?Alert
    {
        $severity = array_flip(AlertLevel::all());

        return $alerts
            ->filter(fn (Alert $alert): bool => $alert->targetsDisplay($display->id))
            ->sortByDesc(fn (Alert $alert): array => [$severity[$alert->level] ?? 0, $alert->occurred_at->getTimestamp(), $alert->id])
            ->first();
    }
}
