<?php

namespace App\Http\Middleware;

use App\Models\PersonalAccessToken;
use App\Models\Vendor;
use App\Services\Tenancy\TenantGuardService;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenantContext
{
    public function __construct(
        protected TenantContext $tenantContext,
        protected TenantGuardService $tenantGuard
    ) {}

    /**
     * Resolve and enforce the active multi-tenant context for the incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $this->tenantContext->reset();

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

        $this->tenantContext->setActor($user);

        $requestedVendorId = $this->extractRequestedVendorId($request);

        try {
            if ($user->isSuperAdmin()) {
                if ($requestedVendorId !== null) {
                    $this->tenantContext->bypass(false)->setVendorId($requestedVendorId);
                } else {
                    $this->tenantContext->bypass(true)->setVendorId(null);
                }

                return $next($request);
            }

            if ($user->isVendor()) {
                $authorizedVendorId = $this->tenantGuard->resolveAuthorizedVendorId($user, $requestedVendorId);
                $this->tenantContext->bypass(false)->setVendorId($authorizedVendorId);

                return $next($request);
            }

            if ($requestedVendorId !== null) {
                throw new AuthorizationException('Drivers are not permitted to access vendor tenant contexts.');
            }

            $this->tenantContext->bypass(false)->setVendorId(null);
        } catch (AuthorizationException $e) {
            $this->tenantContext->reset();

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'status' => 'error',
                    'message' => $e->getMessage() ?: 'Forbidden: Invalid tenant access.',
                ], 403);
            }

            abort(403, $e->getMessage() ?: 'Forbidden: Invalid tenant access.');
        }

        return $next($request);
    }

    protected function extractRequestedVendorId(Request $request): ?int
    {
        $apiToken = $request->attributes->get('api_token');
        $tokenVendorId = $apiToken instanceof PersonalAccessToken ? $apiToken->vendor_id : null;
        $sessionVendorId = $request->hasSession() ? $request->session()->get('active_vendor_id') : null;

        $candidate = $request->header('X-Vendor-Id')
            ?? $request->route('vendor_id')
            ?? $request->input('vendor_id')
            ?? $tokenVendorId
            ?? $sessionVendorId;

        if ($candidate === null || $candidate === '') {
            $routeVendor = $request->route('vendor');
            if ($routeVendor instanceof Vendor) {
                return $routeVendor->id;
            }
            if (is_numeric($routeVendor)) {
                return (int) $routeVendor;
            }

            return null;
        }

        if (is_numeric($candidate)) {
            return (int) $candidate;
        }

        $vendor = Vendor::where('code', (string) $candidate)->first();

        return $vendor?->id ?? -1;
    }
}
