<?php

namespace App\Http\Middleware;

use App\Services\Auth\DeviceAuthService;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateIoTDevice
{
    public function __construct(
        protected DeviceAuthService $deviceAuthService,
        protected TenantContext $tenantContext
    ) {}

    /**
     * Authenticate IoT Edge devices using header-based credentials (never URL query strings).
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (
            $request->query('secret') !== null
            || $request->query('device_secret') !== null
            || $request->query('token') !== null
            || $request->query('password') !== null
        ) {
            return response()->json([
                'status' => 'error',
                'message' => 'Device credentials must never be transmitted in URL query parameters.',
            ], 400);
        }

        $identifier = trim((string) $request->header('X-Device-Id', ''));
        $secret = (string) $request->header('X-Device-Secret', '');

        if ($identifier === '' || $secret === '') {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthenticated: X-Device-Id and X-Device-Secret headers are required.',
            ], 401);
        }

        $auth = $this->deviceAuthService->authenticate($identifier, $secret);

        if (! $auth) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthenticated: Invalid, revoked, or inactive device credentials.',
            ], 401);
        }

        $this->tenantContext
            ->reset()
            ->bypass(false)
            ->setVendorId((int) $auth['device']->vendor_id);

        $request->attributes->set('iot_device', $auth['device']);
        $request->attributes->set('device_credential', $auth['credential']);

        return $next($request);
    }
}
