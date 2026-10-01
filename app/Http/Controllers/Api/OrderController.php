<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrderRequest;
use App\Models\AuthorizedSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

class OrderController extends Controller
{
    /**
     * Records a new order. Pushing a known `external_id` again is a no-op that returns the stored order (200).
     */
    public function store(StoreOrderRequest $request): JsonResponse
    {
        $sender = AuthorizedSender::fromRequest($request);
        $data = $request->validated();

        $attributes = [
            'amount' => $data['amount'],
            'currency' => $data['currency'] ?? 'EUR',
            'items_count' => $data['items_count'],
            'ordered_at' => Carbon::parse($data['ordered_at'])->setTimezone(config('app.timezone')),
        ];

        $order = isset($data['external_id'])
            ? $sender->orders()->firstOrCreate(['external_id' => $data['external_id']], $attributes)
            : $sender->orders()->create($attributes);

        return response()->json(['id' => $order->id], $order->wasRecentlyCreated ? 201 : 200);
    }
}
