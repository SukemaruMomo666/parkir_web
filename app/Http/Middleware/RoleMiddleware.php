<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, string $role): Response
    {
        if (! Auth::check()) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            return redirect()->guest('/login')->with('error', 'Please sign in to access this page.');
        }

        $user = Auth::user();

        // 1. Account Status Enforcement (blocks both Suspended and Inactive)
        if ($user->isInactive()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $msg = $user->isSuspended()
                ? 'Your account has been suspended. Please contact platform administration.'
                : 'Your account is currently inactive. Please contact platform administration.';

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => $msg], 403);
            }

            return redirect('/login')->with('error', $msg);
        }

        // 2. Role-Based Portal Access Enforcement
        $authorized = match (strtolower($role)) {
            'admin', 'super_admin', 'superadmin', 'platform' => $user->isPlatformStaff(),
            'vendor', 'vendor_staff' => $user->isVendor() || $user->isSuperAdmin(),
            'driver' => $user->isDriver() || $user->isVendor() || $user->isPlatformStaff(),
            default => $user->hasRole($role),
        };

        if (! $authorized) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'Forbidden: You do not have permissions to access this portal.',
                ], 403);
            }

            return redirect($user->dashboardRoute())
                ->with('error', 'Access denied: You do not have permission to access that area.');
        }

        return $next($request);
    }
}
