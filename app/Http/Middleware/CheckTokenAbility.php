<?php

namespace App\Http\Middleware;

use App\Models\PersonalAccessToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckTokenAbility
{
    /**
     * Enforce token abilities when request is authenticated via PersonalAccessToken.
     */
    public function handle(Request $request, Closure $next, string $abilities): Response
    {
        $apiToken = $request->attributes->get('api_token');

        if (! $apiToken instanceof PersonalAccessToken) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthenticated: Valid personal access token required.',
            ], 401);
        }

        $required = array_filter(array_map('trim', explode('|', $abilities)));
        $allowed = false;
        foreach ($required as $ability) {
            if ($apiToken->can($ability)) {
                $allowed = true;
                break;
            }
        }

        if (! $allowed) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden: Token does not have the required ability.',
            ], 403);
        }

        return $next($request);
    }
}
