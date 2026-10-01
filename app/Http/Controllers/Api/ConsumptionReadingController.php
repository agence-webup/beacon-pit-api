<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreConsumptionReadingRequest;
use App\Models\AuthorizedSender;
use App\Support\Consumption\ConsumptionRecorder;
use App\Support\ConsumptionKind;
use App\Support\ConsumptionMetric;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

class ConsumptionReadingController extends Controller
{
    /**
     * Records a reading as a sample: 201 when it opens a new time slot, 200 when it is merged into the current one.
     */
    public function store(StoreConsumptionReadingRequest $request, ConsumptionRecorder $recorder): JsonResponse
    {
        $data = $request->validated();
        $kind = $data['kind'] ?? ConsumptionKind::Electricity;

        ['reading' => $reading, 'created' => $created] = $recorder->record(
            AuthorizedSender::fromRequest($request),
            $data['location'],
            $kind,
            $data['metric'] ?? ConsumptionMetric::Instant,
            (float) $data['value'],
            $data['unit'] ?? ConsumptionKind::defaultUnit($kind),
            isset($data['measured_at'])
                ? Carbon::parse($data['measured_at'])->setTimezone(config('app.timezone'))
                : now(),
        );

        return response()->json(['id' => $reading->id], $created ? 201 : 200);
    }
}
