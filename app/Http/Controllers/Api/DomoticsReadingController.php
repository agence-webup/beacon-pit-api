<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDomoticsReadingRequest;
use App\Models\AuthorizedSender;
use App\Support\Domotics\DomoticsSampleRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

class DomoticsReadingController extends Controller
{
    /**
     * Records the latest value of a measure: 201 the first time a place reports it, 200 afterwards.
     * A value older than the one already stored is ignored (200), so a late retry cannot overwrite a newer one.
     * Every push also feeds the history used by the daily, weekly and monthly statistics.
     */
    public function store(StoreDomoticsReadingRequest $request, DomoticsSampleRecorder $recorder): JsonResponse
    {
        $data = $request->validated();
        $measuredAt = isset($data['measured_at'])
            ? Carbon::parse($data['measured_at'])->setTimezone(config('app.timezone'))
            : now();

        $sender = AuthorizedSender::fromRequest($request);
        $recorder->record($sender, $data['location'], $data['metric'], (float) $data['value'], $measuredAt);

        $reading = $sender->domoticsReadings()->firstOrNew([
            'location' => $data['location'],
            'metric' => $data['metric'],
        ]);
        $created = ! $reading->exists;

        if ($created || $measuredAt->gte($reading->measured_at)) {
            $reading->fill(['value' => $data['value'], 'measured_at' => $measuredAt])->save();
        }

        return response()->json(['id' => $reading->id], $created ? 201 : 200);
    }
}
