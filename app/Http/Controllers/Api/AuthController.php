<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\ApiTokenService;
use App\Services\Tenancy\TenantGuardService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function __construct(
        protected ApiTokenService $apiTokenService,
        protected AuditLogger $auditLogger,
        protected TenantGuardService $tenantGuard
    ) {}

    /**
     * Handle incoming API login requests (both /api/login and /api/v1/auth/login).
     */
    public function login(Request $request): JsonResponse
    {
        if ($request->query('password') !== null || $request->query('login') !== null || $request->query('email') !== null) {
            return response()->json([
                'status' => 'error',
                'message' => 'Kredensial tidak boleh dikirim melalui URL query parameters.',
            ], 400);
        }

        $input = $request->all();
        if (! isset($input['login']) && isset($input['email'])) {
            $input['login'] = $input['email'];
        }

        $validator = Validator::make($input, [
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
            'client_type' => ['nullable', 'string', 'in:api,web,desktop,flutter,external'],
            'token_name' => ['nullable', 'string', 'max:100'],
            'device_name' => ['nullable', 'string', 'max:120'],
            'abilities' => ['nullable', 'array'],
            'abilities.*' => ['string', 'max:100'],
            'vendor_id' => ['nullable', 'integer'],
        ], [
            'login.required' => 'Email atau username wajib diisi.',
            'password.required' => 'Password wajib diisi.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data login tidak lengkap',
                'errors' => $validator->errors(),
            ], 422);
        }

        $loginIdentifier = trim((string) $input['login']);
        $password = (string) $input['password'];

        $throttleKey = Str::transliterate(Str::lower($loginIdentifier) . '|' . $request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return response()->json([
                'status' => 'error',
                'message' => "Terlalu banyak percobaan login. Silakan coba lagi dalam {$seconds} detik.",
                'retry_after' => $seconds,
            ], 429);
        }

        $isEmail = filter_var($loginIdentifier, FILTER_VALIDATE_EMAIL);
        $user = User::query()
            ->when($isEmail, fn ($query) => $query->where('email', $loginIdentifier))
            ->when(! $isEmail, fn ($query) => $query->where('phone', $loginIdentifier)->orWhere('email', $loginIdentifier))
            ->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            RateLimiter::hit($throttleKey, 60);

            $this->auditLogger->record(
                action: 'auth.api_login_failed',
                auditable: $user,
                newValues: ['identifier' => $loginIdentifier, 'reason' => 'invalid_credentials'],
                actor: $user
            );

            return response()->json([
                'status' => 'error',
                'message' => 'Email atau password tidak sesuai',
            ], 401);
        }

        if ($user->isInactive()) {
            RateLimiter::hit($throttleKey, 60);

            $this->auditLogger->record(
                action: 'auth.api_login_failed',
                auditable: $user,
                newValues: ['identifier' => $loginIdentifier, 'reason' => 'inactive_or_suspended'],
                actor: $user
            );

            return response()->json([
                'status' => 'error',
                'message' => 'Akun Anda sedang dinonaktifkan. Silakan hubungi administrator.',
            ], 403);
        }

        $requestedVendorId = isset($input['vendor_id']) ? (int) $input['vendor_id'] : null;
        $authorizedVendorId = null;

        try {
            if ($requestedVendorId !== null) {
                $authorizedVendorId = $this->tenantGuard->resolveAuthorizedVendorId($user, $requestedVendorId);
            } elseif ($user->isVendor()) {
                $authorizedVendorId = $user->resolvedVendorId();
            }
        } catch (AuthorizationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 403);
        }

        RateLimiter::clear($throttleKey);

        try {
            $user->update([
                'last_login_at' => now(),
                'last_login_ip' => $request->ip(),
            ]);
        } catch (\Throwable $e) {
            // Non-critical telemetry logging
        }

        $clientType = $input['client_type'] ?? 'api';
        $tokenName = $input['token_name'] ?? "{$clientType}-token";
        $deviceName = $input['device_name'] ?? null;
        $abilities = $input['abilities'] ?? ['*'];

        $issued = $this->apiTokenService->issueToken(
            user: $user,
            name: $tokenName,
            abilities: $abilities,
            clientType: $clientType,
            deviceName: $deviceName,
            vendorId: $authorizedVendorId,
            ip: $request->ip()
        );

        $this->auditLogger->record(
            action: 'auth.api_login_success',
            auditable: $user,
            newValues: [
                'client_type' => $clientType,
                'token_id' => $issued['access_token']->id,
                'vendor_id' => $authorizedVendorId,
            ],
            actor: $user,
            vendorId: $authorizedVendorId
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Login berhasil',
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role ?? $user->account_type ?? 'Registered Driver',
                    'roles' => $user->canonicalRoleSlugs($authorizedVendorId),
                    'permissions' => $user->effectivePermissions($authorizedVendorId),
                    'active_vendor_id' => $authorizedVendorId,
                ],
                'token' => $issued['plain_text_token'],
                'token_type' => 'Bearer',
                'expires_at' => $issued['access_token']->expires_at?->toIso8601String(),
                'abilities' => $issued['access_token']->abilities,
            ],
        ], 200);
    }

    /**
     * Retrieve authenticated user profile, roles, permissions, and vendor memberships.
     */
    public function user(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthenticated',
            ], 401);
        }

        $apiToken = $request->attributes->get('api_token');
        $vendorId = ($apiToken instanceof PersonalAccessToken ? $apiToken->vendor_id : null)
            ?? $user->resolvedVendorId();

        return response()->json([
            'status' => 'success',
            'message' => 'Data pengguna berhasil diambil',
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'status' => $user->status,
                    'role' => $user->role ?? $user->account_type ?? 'Registered Driver',
                    'roles' => $user->canonicalRoleSlugs($vendorId),
                    'permissions' => $user->effectivePermissions($vendorId),
                    'active_vendor_id' => $vendorId,
                    'authorized_vendor_ids' => $user->authorizedVendorIds(),
                ],
            ],
        ], 200);
    }

    /**
     * Revoke current Bearer token (DB token and legacy cache token).
     */
    public function logout(Request $request): JsonResponse
    {
        $token = $request->bearerToken();
        $user = $request->user();

        if ($token) {
            $tokenHash = hash('sha256', $token);
            Cache::forget("api_token:{$tokenHash}");
        }

        $apiToken = $request->attributes->get('api_token');
        if ($apiToken instanceof PersonalAccessToken) {
            $this->apiTokenService->revokeToken($apiToken);
        }

        if ($user) {
            $this->auditLogger->record(
                action: 'auth.api_logout',
                auditable: $user,
                newValues: ['token_id' => $apiToken?->id],
                actor: $user
            );
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Logout berhasil. Token telah dicabut.',
        ], 200);
    }

    /**
     * Revoke all active tokens for the authenticated user.
     */
    public function logoutAll(Request $request): JsonResponse
    {
        $user = $request->user();
        $revokedCount = $this->apiTokenService->revokeAllForUser($user);

        $this->auditLogger->record(
            action: 'auth.api_logout_all',
            auditable: $user,
            newValues: ['revoked_count' => $revokedCount],
            actor: $user
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Seluruh token aktif telah dicabut.',
            'data' => ['revoked_count' => $revokedCount],
        ]);
    }

    /**
     * Rotate current API token and return a fresh Bearer token.
     */
    public function refresh(Request $request): JsonResponse
    {
        $apiToken = $request->attributes->get('api_token');
        if (! $apiToken instanceof PersonalAccessToken) {
            return response()->json([
                'status' => 'error',
                'message' => 'Token refresh requires a database-backed personal access token.',
            ], 400);
        }

        $user = $request->user();
        $rotated = $this->apiTokenService->rotateToken($apiToken, $request->ip());

        $this->auditLogger->record(
            action: 'auth.api_token_rotated',
            auditable: $user,
            oldValues: ['old_token_id' => $apiToken->id],
            newValues: ['new_token_id' => $rotated['access_token']->id],
            actor: $user,
            vendorId: $rotated['access_token']->vendor_id
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Token berhasil diperbarui.',
            'data' => [
                'token' => $rotated['plain_text_token'],
                'token_type' => 'Bearer',
                'expires_at' => $rotated['access_token']->expires_at?->toIso8601String(),
                'abilities' => $rotated['access_token']->abilities,
            ],
        ]);
    }

    /**
     * List active non-revoked tokens for device/session management.
     */
    public function tokens(Request $request): JsonResponse
    {
        $tokens = $request->user()
            ->personalAccessTokens()
            ->whereNull('revoked_at')
            ->orderByDesc('created_at')
            ->get(['id', 'name', 'client_type', 'device_name', 'vendor_id', 'abilities', 'last_used_at', 'expires_at', 'created_at']);

        return response()->json([
            'status' => 'success',
            'data' => $tokens,
        ]);
    }

    /**
     * Revoke a specific token belonging to the authenticated user.
     */
    public function revokeTokenById(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $token = $user->personalAccessTokens()->whereKey($id)->first();

        if (! $token) {
            return response()->json([
                'status' => 'error',
                'message' => 'Token tidak ditemukan.',
            ], 404);
        }

        $this->apiTokenService->revokeToken($token);

        $this->auditLogger->record(
            action: 'auth.api_token_revoked',
            auditable: $user,
            newValues: ['revoked_token_id' => $token->id],
            actor: $user
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Token berhasil dicabut.',
        ]);
    }

    /**
     * Trigger password reset link without leaking account existence.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email', 'max:255'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data permintaan reset password tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $email = strtolower(trim((string) $request->input('email')));
        $throttleKey = 'api-pwd-reset:' . $email . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return response()->json([
                'status' => 'error',
                'message' => "Terlalu banyak permintaan reset password. Coba lagi dalam {$seconds} detik.",
                'retry_after' => $seconds,
            ], 429);
        }

        RateLimiter::hit($throttleKey, 60);

        $user = User::where('email', $email)->first();

        try {
            Password::sendResetLink(['email' => $email]);
        } catch (\Throwable $e) {
            // Mail transport may not be configured in local/offline tests; keep non-enumerating response.
        }

        $this->auditLogger->record(
            action: 'auth.api_password_reset_requested',
            auditable: $user,
            newValues: ['email' => $email],
            actor: $user
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Jika email terdaftar di NusaPark, tautan reset password telah dikirim.',
        ], 200);
    }
}
