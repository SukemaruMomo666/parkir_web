<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Tenancy\TenantGuardService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function __construct(
        protected AuditLogger $auditLogger,
        protected TenantGuardService $tenantGuard
    ) {}

    /**
     * Display the login view or redirect if already authenticated.
     */
    public function showLoginForm(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect(Auth::user()->dashboardRoute());
        }

        return view('auth', ['mode' => 'login']);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function login(Request $request): JsonResponse|RedirectResponse
    {
        // 1. Server-side validation
        $validated = $request->validate([
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ]);

        $loginIdentifier = trim($validated['login']);
        $password = $validated['password'];
        $remember = $request->boolean('remember');

        // 2. Rate limiting / Throttling by IP and Identifier
        $throttleKey = Str::transliterate(Str::lower($loginIdentifier) . '|' . $request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $message = "Too many login attempts. Please try again in {$seconds} seconds.";

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'error',
                    'message' => $message,
                    'retry_after' => $seconds,
                ], 429);
            }

            return back()->withInput($request->only('login', 'remember'))->withErrors([
                'login' => $message,
            ]);
        }

        // 3. Database lookup by email or phone
        $isEmail = filter_var($loginIdentifier, FILTER_VALIDATE_EMAIL);
        $user = User::query()
            ->when($isEmail, fn ($query) => $query->where('email', $loginIdentifier))
            ->when(! $isEmail, fn ($query) => $query->where('phone', $loginIdentifier)->orWhere('email', $loginIdentifier))
            ->first();

        // 4. Verify password securely using Laravel's Hash::check()
        if (! $user || ! Hash::check($password, $user->password)) {
            RateLimiter::hit($throttleKey, 60);

            $this->auditLogger->record(
                action: 'auth.login_failed',
                auditable: $user,
                newValues: ['identifier' => $loginIdentifier, 'reason' => 'invalid_credentials'],
                actor: $user
            );

            $genericErrorMessage = 'The provided credentials do not match our records.';

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'error',
                    'message' => $genericErrorMessage,
                    'errors' => [
                        'login' => [$genericErrorMessage],
                    ],
                ], 422);
            }

            return back()->withInput($request->only('login', 'remember'))->withErrors([
                'login' => $genericErrorMessage,
            ]);
        }

        // 5. Account status checks (Suspended or Inactive)
        if ($user->isInactive()) {
            RateLimiter::hit($throttleKey, 60);

            $this->auditLogger->record(
                action: 'auth.login_failed',
                auditable: $user,
                newValues: ['identifier' => $loginIdentifier, 'reason' => 'account_inactive_or_suspended'],
                actor: $user
            );

            $suspendedMessage = $user->isSuspended()
                ? 'Your account has been suspended. Please contact platform administration.'
                : 'Your account is currently inactive. Please contact platform administration.';

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'error',
                    'message' => $suspendedMessage,
                ], 403);
            }

            return back()->withInput($request->only('login'))->withErrors([
                'login' => $suspendedMessage,
            ]);
        }

        // 6. Clear rate limiter on successful authentication
        RateLimiter::clear($throttleKey);

        // 7. Log in user and regenerate session to protect against session fixation
        Auth::login($user, $remember);
        $request->session()->regenerate();

        // Bind default vendor context if user belongs to a vendor
        if ($user->isVendor() && $user->resolvedVendorId() !== null) {
            $request->session()->put('active_vendor_id', $user->resolvedVendorId());
        } else {
            $request->session()->forget('active_vendor_id');
        }

        // Update login audit telemetry
        try {
            $user->update([
                'last_login_at' => now(),
                'last_login_ip' => $request->ip(),
            ]);
        } catch (\Throwable $e) {
            // Non-blocking telemetry
        }

        $this->auditLogger->record(
            action: 'auth.login_success',
            auditable: $user,
            newValues: ['channel' => 'web'],
            actor: $user
        );

        // 8. Role-aware redirect resolution with validation against privilege bypass
        $targetDashboard = $user->dashboardRoute();
        $intendedUrl = redirect()->intended($targetDashboard)->getTargetUrl();

        $finalDestination = $targetDashboard;
        if (! empty($intendedUrl) && str_starts_with($intendedUrl, url('/'))) {
            $path = parse_url($intendedUrl, PHP_URL_PATH) ?? '';
            if (str_starts_with($path, '/admin') && ! $user->isPlatformStaff()) {
                $finalDestination = $targetDashboard;
            } elseif (str_starts_with($path, '/vendor') && ! $user->isVendor() && ! $user->isSuperAdmin()) {
                $finalDestination = $targetDashboard;
            } else {
                $finalDestination = $intendedUrl;
            }
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Signed in successfully. Redirecting...',
                'redirect' => $finalDestination,
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'account_type' => $user->account_type,
                    'role' => $user->role,
                ],
            ]);
        }

        return redirect()->to($finalDestination);
    }

    /**
     * Terminate the authenticated session.
     */
    public function logout(Request $request): RedirectResponse|JsonResponse
    {
        $user = Auth::user();

        if ($user) {
            $this->auditLogger->record(
                action: 'auth.logout',
                auditable: $user,
                newValues: ['channel' => 'web'],
                actor: $user
            );
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Signed out successfully.',
                'redirect' => route('login'),
            ]);
        }

        return redirect('/login')->with('success', 'You have been signed out successfully.');
    }

    /**
     * Display registration view or redirect if already authenticated.
     */
    public function showRegisterForm(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect(Auth::user()->dashboardRoute());
        }

        return view('auth', ['mode' => 'register']);
    }

    /**
     * Handle user account registration.
     */
    public function register(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'phone' => ['nullable', 'string', 'max:30', 'unique:users,phone'],
            'terms' => ['accepted'],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => strtolower(trim($validated['email'])),
            'phone' => ! empty($validated['phone']) ? trim($validated['phone']) : null,
            'password' => Hash::make($validated['password']),
            'account_type' => 'Driver',
            'role' => 'Registered Driver',
            'status' => 'Active',
            'email_verified_at' => now(),
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        $this->auditLogger->record(
            action: 'auth.register',
            auditable: $user,
            newValues: ['account_type' => 'Driver', 'channel' => 'web'],
            actor: $user
        );

        $dashboard = $user->dashboardRoute();

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Account created successfully. Welcome to NusaPark!',
                'redirect' => $dashboard,
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'account_type' => $user->account_type,
                    'role' => $user->role,
                ],
            ]);
        }

        return redirect()->to($dashboard)->with('success', 'Welcome to NusaPark! Your account has been created.');
    }

    /**
     * Display forgot password view.
     */
    public function showForgotPasswordForm(): View
    {
        return view('auth', ['mode' => 'forgot']);
    }

    /**
     * Issue a hashed password reset token in password_reset_tokens without revealing account existence.
     */
    public function sendPasswordResetLink(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $email = strtolower(trim($validated['email']));
        $throttleKey = 'pw-reset|' . $email . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $msg = "Too many reset attempts. Please try again in {$seconds} seconds.";

            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $msg], 429)
                : back()->withErrors(['email' => $msg]);
        }

        RateLimiter::hit($throttleKey, 60);

        $user = User::where('email', $email)->first();
        if ($user && $user->isActive()) {
            $plainToken = Str::random(64);
            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $email],
                [
                    'token' => Hash::make($plainToken),
                    'created_at' => now(),
                ]
            );

            $this->auditLogger->record(
                action: 'auth.password_reset_requested',
                auditable: $user,
                newValues: ['email' => $email],
                actor: $user
            );
        }

        $genericMsg = 'If an account matches that email, password reset instructions have been sent.';

        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'message' => $genericMsg]);
        }

        return back()->with('success', $genericMsg);
    }

    public function showResetPasswordForm(Request $request, string $token): View
    {
        return view('auth', [
            'mode' => 'forgot',
            'resetToken' => $token,
            'resetEmail' => $request->query('email'),
        ]);
    }

    /**
     * Verify password reset token and update password securely.
     */
    public function resetPassword(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $email = strtolower(trim($validated['email']));
        $record = DB::table('password_reset_tokens')->where('email', $email)->first();
        $expireMinutes = (int) config('nusapark_auth.password_reset_expire_minutes', 60);

        if (
            ! $record
            || ! Hash::check($validated['token'], $record->token)
            || now()->diffInMinutes($record->created_at) > $expireMinutes
        ) {
            $msg = 'Password reset token is invalid or has expired.';

            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $msg], 422)
                : back()->withErrors(['email' => $msg]);
        }

        $user = User::where('email', $email)->first();
        if (! $user) {
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => 'Account not found.'], 404)
                : back()->withErrors(['email' => 'Account not found.']);
        }

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'remember_token' => Str::random(60),
        ])->save();

        DB::table('password_reset_tokens')->where('email', $email)->delete();

        $this->auditLogger->record(
            action: 'auth.password_reset_completed',
            auditable: $user,
            newValues: ['email' => $email],
            actor: $user
        );

        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'message' => 'Password has been reset successfully.']);
        }

        return redirect()->route('login')->with('success', 'Password has been reset successfully.');
    }

    /**
     * Display verification view.
     */
    public function showVerifyForm(): View
    {
        return view('auth', ['mode' => 'verify']);
    }

    public function resendVerificationEmail(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->route('login');
        }

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $this->auditLogger->record(
            action: 'auth.verification_sent',
            auditable: $user,
            newValues: ['email' => $user->email],
            actor: $user
        );

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Verification link generated.',
                'verification_url' => app()->environment(['local', 'testing']) ? $verificationUrl : null,
            ]);
        }

        return back()->with('success', 'A new verification link has been sent.');
    }

    public function verifyEmail(Request $request, int $id, string $hash): JsonResponse|RedirectResponse
    {
        $user = User::findOrFail($id);

        if (! hash_equals(sha1($user->email), $hash)) {
            abort(403, 'Invalid verification hash.');
        }

        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();

            $this->auditLogger->record(
                action: 'auth.email_verified',
                auditable: $user,
                newValues: ['email' => $user->email],
                actor: $user
            );
        }

        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'message' => 'Email verified successfully.']);
        }

        return redirect($user->dashboardRoute())->with('success', 'Email verified successfully.');
    }

    /**
     * Switch active vendor context in web session after strict backend authorization check.
     */
    public function switchVendorContext(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'vendor_id' => ['required', 'integer'],
        ]);

        $user = $request->user();
        $vendorId = (int) $validated['vendor_id'];

        try {
            $this->tenantGuard->assertUserCanAccessVendor($user, $vendorId);
        } catch (AuthorizationException $e) {
            if ($request->expectsJson()) {
                return response()->json(['status' => 'error', 'message' => $e->getMessage()], 403);
            }

            abort(403, $e->getMessage());
        }

        $request->session()->put('active_vendor_id', $vendorId);

        $this->auditLogger->record(
            action: 'auth.context_switched',
            auditable: $user,
            newValues: ['active_vendor_id' => $vendorId],
            actor: $user,
            vendorId: $vendorId
        );

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'active_vendor_id' => $vendorId,
            ]);
        }

        return back()->with('success', 'Vendor context switched.');
    }
}
