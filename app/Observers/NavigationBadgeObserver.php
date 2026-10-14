<?php

namespace App\Observers;

use App\Events\NavigationBadgesChanged;
use App\Models\DisplayEvent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Refreshes the counters of the admin menu when an alert changes or a display error is recorded.
 *
 * A broadcast that fails (Reverb stopped) must never break what raised it: a panel reporting an error or a sender
 * resolving an alert. The menu then catches up at the next page load.
 */
class NavigationBadgeObserver
{
    public function saved(Model $model): void
    {
        $this->refresh($model);
    }

    public function deleted(Model $model): void
    {
        $this->refresh($model);
    }

    private function refresh(Model $model): void
    {
        // Only errors are counted by the journal: the other events are far too frequent to be worth a broadcast.
        if ($model instanceof DisplayEvent && $model->type !== DisplayEvent::Error) {
            return;
        }

        if (config('broadcasting.default') !== 'reverb') {
            return;
        }

        try {
            NavigationBadgesChanged::dispatch();
        } catch (Throwable $exception) {
            Log::warning('Navigation badges broadcast failed: '.$exception->getMessage());
        }
    }
}
