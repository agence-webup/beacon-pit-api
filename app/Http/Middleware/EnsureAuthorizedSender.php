<?php

namespace App\Http\Middleware;

use App\Models\AuthorizedSender;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets an enabled authorized sender through when its Bearer token is known and grants the route's ability.
 *
 * Usage: `EnsureAuthorizedSender::class.':orders'`. The sender is then available through
 * {@see AuthorizedSender::fromRequest()}.
 */
class EnsureAuthorizedSender
{
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $token = $request->bearerToken();
        $sender = is_string($token) && $token !== '' ? AuthorizedSender::findByToken($token) : null;

        if ($sender === null || ! $sender->enabled) {
            abort(401, 'Invalid sender token.');
        }

        if (! $sender->allowsAddress($request->ip())) {
            Log::warning('Sender key used from an address that is not allowed', ['sender' => $sender->identifier, 'ip' => $request->ip()]);

            abort(403, 'This sender may not call from this address.');
        }

        if (! $sender->can($ability)) {
            abort(403, "This sender may not push [{$ability}] data.");
        }

        $request->attributes->set('sender', $sender);
        $sender->markUsed();

        return $next($request);
    }
}
