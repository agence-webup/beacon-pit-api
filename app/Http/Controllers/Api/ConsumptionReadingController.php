<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreConsumptionReadingRequest;
use App\Models\AuthorizedSender;
use App\Support\ConsumptionKind;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

class ConsumptionReadingController extends Controller
{
    public function store(StoreConsumptionReadingRequest $request): JsonResponse
    {
        $data = $request->validated();
        $kind = $data['kind'] ?? ConsumptionKind::Electricity;

        $reading = AuthorizedSender::fromRequest($request)->consumptionReadings()->create([
            'location' => $data['location'],
            'kind' => $kind,
            'value' => $data['value'],
            'unit' => $data['unit'] ?? ConsumptionKind::defaultUnit($kind),
            'measured_at' => isset($data['measured_at'])
                ? Carbon::parse($data['measured_at'])->setTimezone(config('app.timezone'))
                : now(),
        ]);

        return response()->json(['id' => $reading->id], 201);
    }
}
