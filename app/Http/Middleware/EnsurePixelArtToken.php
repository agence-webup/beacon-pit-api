<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets only the pixel art website push drawings: it must send the shared token as a Bearer token.
 */
class EnsurePixelArtToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = config('display.pixel_art.token');
        $given = $request->bearerToken();

        if (! is_string($expected) || $expected === '' || $given === null || ! hash_equals($expected, $given)) {
            abort(401, 'Invalid pixel art token.');
        }

        return $next($request);
    }
}
