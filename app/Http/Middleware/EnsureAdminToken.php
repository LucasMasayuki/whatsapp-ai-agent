<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Demo-grade auth for the panel API: a single bearer token from the env.
 * A multi-agent deployment would use real users (e.g. Laravel Sanctum).
 */
class EnsureAdminToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('admin.api_token');
        $given = (string) $request->bearerToken();

        if ($expected === '' || $given === '' || ! hash_equals($expected, $given)) {
            return response()->json(['message' => 'Unauthenticated.'], Response::HTTP_UNAUTHORIZED);
        }

        return $next($request);
    }
}
