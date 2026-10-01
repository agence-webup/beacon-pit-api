<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePixelArtRequest;
use App\Models\PixelArt;
use Illuminate\Http\JsonResponse;

class PixelArtController extends Controller
{
    public function store(StorePixelArtRequest $request): JsonResponse
    {
        $pixelArt = PixelArt::fromDrawing($request->validated('drawing'));
        $pixelArt->save();

        return response()->json([
            'id' => $pixelArt->id,
            'pixels' => count($pixelArt->pixels),
        ], 201);
    }
}
