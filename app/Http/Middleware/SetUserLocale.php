<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Speaks the signed-in user's language in the admin; a guest (login, password reset) gets the application default.
 */
class SetUserLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User) {
            app()->setLocale($user->preferredLocale());
        }

        return $next($request);
    }
}
