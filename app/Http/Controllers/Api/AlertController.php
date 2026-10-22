<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAlertRequest;
use App\Models\AuthorizedSender;
use App\Models\Display;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AlertController extends Controller
{
    /**
     * Raises an alert. Raising a known `external_id` again updates that alert and reopens it (200).
     */
    public function store(StoreAlertRequest $request): JsonResponse
    {
        $sender = AuthorizedSender::fromRequest($request);
        $data = $request->validated();

        // No `displays` (absent, null or empty) means every display.
        $displayIds = isset($data['displays'])
            ? Display::query()->whereIn('identifier', $data['displays'])->pluck('id')->all()
            : [];

        $attributes = [
            'level' => $data['level'],
            'behavior' => $data['behavior'] ?? null,
            'title' => $data['title'],
            'detail' => $data['detail'] ?? null,
            'all_displays' => $displayIds === [],
            'resolved_at' => null,
        ];

        $alert = isset($data['external_id'])
            ? $sender->alerts()->where('external_id', $data['external_id'])->first()
            : null;

        if (isset($data['occurred_at'])) {
            $attributes['occurred_at'] = Carbon::parse($data['occurred_at'])->setTimezone(config('app.timezone'));
        } elseif ($alert === null || ! $alert->isActive()) {
            // An alert still active and posted again is the same event: it keeps its date, which orders the alerts.
            $attributes['occurred_at'] = now();
        }

        if ($alert === null) {
            $alert = $sender->alerts()->create($attributes + ['external_id' => $data['external_id'] ?? null]);
        } else {
            $alert->update($attributes);
        }

        $alert->displays()->sync($displayIds);

        return response()->json(['id' => $alert->id], $alert->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Marks the sender's alert with this `external_id` as resolved.
     */
    public function resolve(Request $request, string $externalId): JsonResponse
    {
        $alert = AuthorizedSender::fromRequest($request)->alerts()->where('external_id', $externalId)->firstOrFail();
        $alert->resolve();

        return response()->json(['id' => $alert->id, 'resolved_at' => $alert->resolved_at]);
    }
}
