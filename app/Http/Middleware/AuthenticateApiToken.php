<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Auth\ApiTokenService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiToken
{
    public function __construct(
        protected ApiTokenService $apiTokenService
    ) {}

    /**
     * Handle an incoming request for token-protected API endpoints.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if (! $token) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthenticated: Token bearer diperlukan.',
            ], 401);
        }

        $user = null;
        $accessToken = $this->apiTokenService->findValidToken($token);

        if ($accessToken && $accessToken->tokenable instanceof User) {
            $user = $accessToken->tokenable;
            $accessToken->forceFill(['last_used_at' => now()])->save();
            $request->attributes->set('api_token', $accessToken);
        }

        // Legacy cache token fallback for backward compatibility with existing tests/clients
        if (! $user) {
            $tokenHash = hash('sha256', $token);
            $tokenData = Cache::get("api_token:{$tokenHash}");
            if ($tokenData && isset($tokenData['user_id'])) {
                $user = User::find($tokenData['user_id']);
            }
        }

        if (! $user) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthenticated: Token tidak valid atau sudah kadaluarsa.',
            ], 401);
        }

        if ($user->isInactive()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Akun Anda sedang dinonaktifkan. Silakan hubungi administrator.',
            ], 403);
        }

        $request->setUserResolver(fn () => $user);

        return $next($request);
    }
}
