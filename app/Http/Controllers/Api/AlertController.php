<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAlertRequest;
use App\Models\AuthorizedSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

class AlertController extends Controller
{
    public function store(StoreAlertRequest $request): JsonResponse
    {
        $data = $request->validated();

        $alert = AuthorizedSender::fromRequest($request)->alerts()->create([
            'level' => $data['level'],
            'title' => $data['title'],
            'detail' => $data['detail'] ?? null,
            'occurred_at' => isset($data['occurred_at'])
                ? Carbon::parse($data['occurred_at'])->setTimezone(config('app.timezone'))
                : now(),
        ]);

        return response()->json(['id' => $alert->id], 201);
    }
}
