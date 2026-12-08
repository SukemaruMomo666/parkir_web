<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\Auth\RoleRegistry;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable([
    'name',
    'email',
    'google_id',
    'phone',
    'national_id_number',
    'password',
    'account_type',
    'role',
    'vendor_id',
    'primary_vendor_id',
    'status',
    'notification_preferences',
    'email_verified_at',
    'last_login_at',
    'last_login_ip',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'google_id',
        'phone',
        'national_id_number',
        'password',
        'account_type',
        'role',
        'vendor_id',
        'primary_vendor_id',
        'status',
        'notification_preferences',
        'email_verified_at',
        'last_login_at',
        'last_login_ip',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'notification_preferences' => 'array',
            'password' => 'hashed',
        ];
    }

    /**
     * Check if the user is a platform Super Admin.
     */
    public function isSuperAdmin(): bool
    {
        $normalized = RoleRegistry::normalizeRoleSlug($this->role, $this->account_type);
        if ($normalized === RoleRegistry::ROLE_SUPER_ADMIN) {
            return true;
        }

        return $this->roles()->where('roles.slug', RoleRegistry::ROLE_SUPER_ADMIN)->exists();
    }

    /**
     * Check if the user holds any platform-level role (super_admin, admin_support, technical_admin).
     */
    public function isPlatformStaff(): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $normalized = RoleRegistry::normalizeRoleSlug($this->role, $this->account_type);
        if ($normalized !== null && RoleRegistry::isPlatformRole($normalized)) {
            return true;
        }

        return $this->roles()
            ->whereIn('roles.slug', [
                RoleRegistry::ROLE_SUPER_ADMIN,
                RoleRegistry::ROLE_ADMIN_SUPPORT,
                RoleRegistry::ROLE_TECHNICAL_ADMIN,
            ])
            ->exists();
    }

    /**
     * Check if the user is a Vendor / Tenant operator.
     */
    public function isVendor(): bool
    {
        if ($this->account_type === 'Vendor Staff' || $this->account_type === 'Vendor') {
            return true;
        }

        $normalized = RoleRegistry::normalizeRoleSlug($this->role, $this->account_type);
        if ($normalized !== null && RoleRegistry::isVendorRole($normalized)) {
            return true;
        }

        if ($this->primary_vendor_id !== null) {
            return true;
        }

        return $this->roles()
            ->whereIn('roles.slug', [
                RoleRegistry::ROLE_VENDOR_OWNER,
                RoleRegistry::ROLE_VENDOR_MANAGER,
                RoleRegistry::ROLE_PARKING_OPERATOR,
                RoleRegistry::ROLE_FINANCE_STAFF,
                'tenant_admin',
                'ops_manager',
                'finance_manager',
                'field_technician',
            ])
            ->exists();
    }

    /**
     * Check if the user is a Driver motorist.
     */
    public function isDriver(): bool
    {
        if ($this->account_type === 'Driver') {
            return true;
        }

        $normalized = RoleRegistry::normalizeRoleSlug($this->role, $this->account_type);
        if ($normalized === RoleRegistry::ROLE_DRIVER) {
            return true;
        }

        return $this->roles()
            ->whereIn('roles.slug', [RoleRegistry::ROLE_DRIVER, 'registered_driver'])
            ->exists();
    }

    /**
     * Check if the account is active.
     */
    public function isActive(): bool
    {
        return strtolower($this->status ?? 'active') === 'active';
    }

    /**
     * Check if the account is inactive or suspended.
     */
    public function isInactive(): bool
    {
        return ! $this->isActive();
    }

    /**
     * Check if the account is suspended.
     */
    public function isSuspended(): bool
    {
        return strtolower($this->status ?? '') === 'suspended';
    }

    /**
     * Resolve the canonical dashboard route URL for this user's role.
     */
    public function dashboardRoute(): string
    {
        if ($this->isPlatformStaff()) {
            return '/admin/dashboard';
        }

        if ($this->isVendor()) {
            return '/vendor/dashboard';
        }

        return '/dashboard';
    }

    /**
     * Resolve all canonical role slugs held by this user (DB assignments first, legacy fallback only if empty).
     *
     * @return list<string>
     */
    public function canonicalRoleSlugs(?int $vendorId = null): array
    {
        $slugs = [];

        $roleRows = $this->roles()
            ->when($vendorId !== null, function ($q) use ($vendorId) {
                $q->where(function ($inner) use ($vendorId) {
                    $inner->where('role_user.vendor_id', $vendorId)
                        ->orWhereNull('role_user.vendor_id');
                });
            })
            ->pluck('roles.slug')
            ->all();

        foreach ($roleRows as $slug) {
            $slugs[] = RoleRegistry::normalizeRoleSlug($slug) ?? $slug;
        }

        $vendorRows = $this->vendors()
            ->where('vendor_user.status', 'active')
            ->when($vendorId !== null, fn ($q) => $q->where('vendors.id', $vendorId))
            ->get();

        foreach ($vendorRows as $vendorRow) {
            $pivotSlug = $vendorRow->pivot->role_slug ?? null;
            if (! empty($pivotSlug)) {
                $slugs[] = RoleRegistry::normalizeRoleSlug($pivotSlug) ?? $pivotSlug;
            }
        }

        if (empty($slugs)) {
            $legacy = RoleRegistry::normalizeRoleSlug($this->role, $this->account_type);
            if ($legacy !== null) {
                $slugs[] = $legacy;
            }
        }

        return array_values(array_unique($slugs));
    }

    /**
     * Check if user holds a specific RBAC role slug (optionally scoped to a vendor).
     */
    public function hasRole(string $slug, ?int $vendorId = null): bool
    {
        $target = RoleRegistry::normalizeRoleSlug($slug) ?? $slug;

        return in_array($target, $this->canonicalRoleSlugs($vendorId), true);
    }

    /**
     * Check if user has a permission through assigned RBAC roles.
     */
    public function hasPermission(string $permissionSlug, ?int $vendorId = null): bool
    {
        if (! $this->isActive()) {
            return false;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        return in_array($permissionSlug, $this->effectivePermissions($vendorId), true);
    }

    /**
     * Compute effective granular permission slugs for this user.
     *
     * @return list<string>
     */
    public function effectivePermissions(?int $vendorId = null): array
    {
        if (! $this->isActive()) {
            return [];
        }

        if ($this->isSuperAdmin()) {
            return array_keys(RoleRegistry::PERMISSIONS);
        }

        $roleSlugs = $this->canonicalRoleSlugs($vendorId);
        if (empty($roleSlugs)) {
            return [];
        }

        $permissions = [];
        $dbRoles = Role::with('permissions:id,slug')
            ->whereIn('slug', $roleSlugs)
            ->get()
            ->keyBy('slug');

        foreach ($roleSlugs as $slug) {
            $dbRole = $dbRoles->get($slug);
            if ($dbRole && $dbRole->permissions->isNotEmpty()) {
                foreach ($dbRole->permissions as $perm) {
                    $permissions[] = $perm->slug;
                }
            } else {
                foreach (RoleRegistry::permissionsForRole($slug) as $permSlug) {
                    $permissions[] = $permSlug;
                }
            }
        }

        return array_values(array_unique($permissions));
    }

    /**
     * Check whether this user is authorized to access the given vendor tenant.
     */
    public function belongsToVendor(int|Vendor $vendor): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $vendorId = $vendor instanceof Vendor ? $vendor->id : $vendor;

        if ((int) $this->primary_vendor_id === (int) $vendorId) {
            return true;
        }

        if ($this->vendors()
            ->where('vendors.id', $vendorId)
            ->where('vendor_user.status', 'active')
            ->exists()) {
            return true;
        }

        if (! empty($this->vendor_id) && $this->vendor_id !== 'platform') {
            $matched = Vendor::where('id', $vendorId)
                ->where('code', $this->vendor_id)
                ->exists();
            if ($matched) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get all vendor IDs authorized for this user.
     *
     * @return list<int>
     */
    public function authorizedVendorIds(): array
    {
        $ids = $this->vendors()
            ->where('vendor_user.status', 'active')
            ->pluck('vendors.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($this->primary_vendor_id !== null) {
            $ids[] = (int) $this->primary_vendor_id;
        }

        if (! empty($this->vendor_id) && $this->vendor_id !== 'platform') {
            $legacyVendorId = Vendor::where('code', $this->vendor_id)->value('id');
            if ($legacyVendorId !== null) {
                $ids[] = (int) $legacyVendorId;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Resolve the default vendor ID for this user.
     */
    public function resolvedVendorId(): ?int
    {
        if ($this->primary_vendor_id !== null) {
            return (int) $this->primary_vendor_id;
        }

        $primaryPivot = $this->vendors()
            ->where('vendor_user.status', 'active')
            ->orderByDesc('vendor_user.is_primary')
            ->value('vendors.id');

        if ($primaryPivot !== null) {
            return (int) $primaryPivot;
        }

        if (! empty($this->vendor_id) && $this->vendor_id !== 'platform') {
            $legacyId = Vendor::where('code', $this->vendor_id)->value('id');
            if ($legacyId !== null) {
                return (int) $legacyId;
            }
        }

        return null;
    }

    public function primaryVendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'primary_vendor_id');
    }

    public function vendors(): BelongsToMany
    {
        return $this->belongsToMany(Vendor::class, 'vendor_user')
            ->withPivot([
                'role_id',
                'role_slug',
                'is_primary',
                'status',
                'assigned_location_ids',
                'invited_at',
                'joined_at',
            ])
            ->withTimestamps();
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user')
            ->withPivot(['vendor_id', 'assigned_by'])
            ->withTimestamps();
    }

    /**
     * Get the vehicles registered to this user.
     */
    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    public function parkingSessions(): HasMany
    {
        return $this->hasMany(ParkingSession::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'actor_user_id');
    }

    public function personalAccessTokens(): MorphMany
    {
        return $this->morphMany(PersonalAccessToken::class, 'tokenable');
    }
}
