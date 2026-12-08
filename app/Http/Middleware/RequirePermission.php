<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RequirePermission
{
    public function __construct(
        protected TenantContext $tenantContext
    ) {}

    /**
     * Enforce that the authenticated user holds at least one of the required permissions.
     */
    public function handle(Request $request, Closure $next, string $permissions): Response
    {
        $user = $request->user() ?? Auth::user();

        if (! $user) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['status' => 'error', 'message' => 'Unauthenticated.'], 401);
            }

            return redirect()->guest('/login');
        }

        if ($user->isInactive()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Account is inactive or suspended.',
            ], 403);
        }

        $vendorId = $this->tenantContext->getVendorId();
        $requiredList = array_filter(array_map('trim', explode('|', $permissions)));

        $allowed = false;
        foreach ($requiredList as $permission) {
            if ($user->hasPermission($permission, $vendorId)) {
                $allowed = true;
                break;
            }
        }

        if (! $allowed) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Forbidden: Missing required permission.',
                ], 403);
            }

            abort(403, 'Forbidden: Missing required permission.');
        }

        return $next($request);
    }
}
