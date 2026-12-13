<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Only the Helmet worker may push live events: it sends HELMET_EVENTS_TOKEN as a bearer token. */
class HelmetEventsToken
{
    public function handle(Request $request, Closure $next)
    {
        $expected = (string) config('helmet.events_token');
        if ($expected === '') {
            return response()->json(['message' => 'Helmet events token is not configured.'], 503);
        }
        if (! hash_equals($expected, (string) $request->bearerToken())) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        return $next($request);
    }
}
