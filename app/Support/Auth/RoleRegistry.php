<?php

namespace App\Support\Auth;

final class RoleRegistry
{
    public const ROLE_SUPER_ADMIN = 'super_admin';
    public const ROLE_ADMIN_SUPPORT = 'admin_support';
    public const ROLE_TECHNICAL_ADMIN = 'technical_admin';
    public const ROLE_VENDOR_OWNER = 'vendor_owner';
    public const ROLE_VENDOR_MANAGER = 'vendor_manager';
    public const ROLE_PARKING_OPERATOR = 'parking_operator';
    public const ROLE_FINANCE_STAFF = 'finance_staff';
    public const ROLE_DRIVER = 'driver';

    /**
     * Canonical roles grouped by platform, vendor, and driver scopes.
     *
     * @var array<string, array{name: string, scope: string, description: string, is_system: bool}>
     */
    public const ROLES = [
        self::ROLE_SUPER_ADMIN => [
            'name' => 'Super Admin',
            'scope' => 'platform',
            'description' => 'Global platform administrator with full cross-tenant governance.',
            'is_system' => true,
        ],
        self::ROLE_ADMIN_SUPPORT => [
            'name' => 'Admin Support',
            'scope' => 'platform',
            'description' => 'Platform support for user, subscription, billing, and audit monitoring.',
            'is_system' => true,
        ],
        self::ROLE_TECHNICAL_ADMIN => [
            'name' => 'Technical Admin',
            'scope' => 'platform',
            'description' => 'Platform technical operator for national IoT, API clients, and locations.',
            'is_system' => true,
        ],
        self::ROLE_VENDOR_OWNER => [
            'name' => 'Vendor Owner',
            'scope' => 'vendor',
            'description' => 'Tenant owner with full control over their vendor resources.',
            'is_system' => true,
        ],
        self::ROLE_VENDOR_MANAGER => [
            'name' => 'Vendor Manager',
            'scope' => 'vendor',
            'description' => 'Operations manager overseeing vendor facilities, gates, staff, and reports.',
            'is_system' => true,
        ],
        self::ROLE_PARKING_OPERATOR => [
            'name' => 'Parking Operator',
            'scope' => 'vendor',
            'description' => 'Field operator managing slots, sessions, IoT devices, and authorized gate openings.',
            'is_system' => true,
        ],
        self::ROLE_FINANCE_STAFF => [
            'name' => 'Finance Staff',
            'scope' => 'vendor',
            'description' => 'Vendor finance personnel handling transactions, revenue, and reports.',
            'is_system' => true,
        ],
        self::ROLE_DRIVER => [
            'name' => 'Driver',
            'scope' => 'driver',
            'description' => 'Motorist using parking services across vendors.',
            'is_system' => true,
        ],
    ];

    /**
     * Granular platform, vendor, and driver permissions.
     *
     * @var array<string, array{module: string, name: string, description: string}>
     */
    public const PERMISSIONS = [
        // Platform
        'view_platform_dashboard' => ['module' => 'platform', 'name' => 'View Platform Dashboard', 'description' => 'Access national Super Admin dashboard metrics.'],
        'manage_vendors' => ['module' => 'platform', 'name' => 'Manage Vendors', 'description' => 'Create, update, suspend, and inspect vendor tenants.'],
        'manage_all_locations' => ['module' => 'platform', 'name' => 'Manage All Locations', 'description' => 'Oversee parking locations across all vendors.'],
        'manage_all_users' => ['module' => 'platform', 'name' => 'Manage All Users', 'description' => 'Manage platform, vendor, and driver user accounts.'],
        'manage_platform_iot' => ['module' => 'platform', 'name' => 'Manage Platform IoT', 'description' => 'Monitor and manage IoT fleet across vendors.'],
        'manage_subscriptions' => ['module' => 'platform', 'name' => 'Manage Subscriptions', 'description' => 'Manage SaaS subscription plans and vendor subscriptions.'],
        'manage_billing' => ['module' => 'platform', 'name' => 'Manage Billing', 'description' => 'Manage platform invoices and billing reconciliation.'],
        'manage_platform_settings' => ['module' => 'platform', 'name' => 'Manage Platform Settings', 'description' => 'Configure global NusaPark platform defaults.'],
        'manage_api' => ['module' => 'platform', 'name' => 'Manage API', 'description' => 'Manage external API clients, secrets, and policies.'],
        'view_audit_logs' => ['module' => 'platform', 'name' => 'View Audit Logs', 'description' => 'Inspect immutable security and operational audit trails.'],

        // Vendor
        'view_vendor_dashboard' => ['module' => 'vendor', 'name' => 'View Vendor Dashboard', 'description' => 'Access vendor tenant operational overview.'],
        'manage_vendor_profile' => ['module' => 'vendor', 'name' => 'Manage Vendor Profile', 'description' => 'Update vendor legal and organization details.'],
        'manage_locations' => ['module' => 'vendor', 'name' => 'Manage Locations', 'description' => 'Create and manage vendor parking locations.'],
        'manage_parking_areas' => ['module' => 'vendor', 'name' => 'Manage Parking Areas', 'description' => 'Manage floors and zones within vendor locations.'],
        'manage_parking_slots' => ['module' => 'vendor', 'name' => 'Manage Parking Slots', 'description' => 'Manage individual parking slots and statuses.'],
        'manage_gates' => ['module' => 'vendor', 'name' => 'Manage Gates', 'description' => 'Configure entry and exit parking barriers.'],
        'open_gate' => ['module' => 'vendor', 'name' => 'Open Gate', 'description' => 'Issue authorized commands to open/close parking barriers.'],
        'manage_parking_rates' => ['module' => 'vendor', 'name' => 'Manage Parking Rates', 'description' => 'Configure location parking tariffs and rules.'],
        'view_parking_sessions' => ['module' => 'vendor', 'name' => 'View Parking Sessions', 'description' => 'View active and historical vendor parking sessions.'],
        'manage_parking_sessions' => ['module' => 'vendor', 'name' => 'Manage Parking Sessions', 'description' => 'Flag, resolve, or adjust vendor parking sessions.'],
        'view_transactions' => ['module' => 'vendor', 'name' => 'View Transactions', 'description' => 'View vendor payment transactions and settlements.'],
        'manage_transactions' => ['module' => 'vendor', 'name' => 'Manage Transactions', 'description' => 'Reconcile or update transaction statuses.'],
        'view_revenue' => ['module' => 'vendor', 'name' => 'View Revenue', 'description' => 'Access vendor revenue analytics.'],
        'view_reports' => ['module' => 'vendor', 'name' => 'View Reports', 'description' => 'View and export operational and financial reports.'],
        'manage_staff' => ['module' => 'vendor', 'name' => 'Manage Staff', 'description' => 'Invite, update, and deactivate vendor staff members.'],
        'manage_iot_devices' => ['module' => 'vendor', 'name' => 'Manage IoT Devices', 'description' => 'Manage vendor IoT devices and rotate/revoke credentials.'],
        'manage_vendor_settings' => ['module' => 'vendor', 'name' => 'Manage Vendor Settings', 'description' => 'Configure vendor operational defaults and policies.'],

        // Driver
        'manage_own_profile' => ['module' => 'driver', 'name' => 'Manage Own Profile', 'description' => 'Update personal profile, password, and notification preferences.'],
        'manage_own_vehicles' => ['module' => 'driver', 'name' => 'Manage Own Vehicles', 'description' => 'Register, update, and remove own vehicles.'],
        'search_locations' => ['module' => 'driver', 'name' => 'Search Locations', 'description' => 'Discover active parking locations across vendors.'],
        'create_reservations' => ['module' => 'driver', 'name' => 'Create Reservations', 'description' => 'Book and manage own parking slot reservations.'],
        'view_own_sessions' => ['module' => 'driver', 'name' => 'View Own Sessions', 'description' => 'View own active and past parking sessions.'],
        'view_own_transactions' => ['module' => 'driver', 'name' => 'View Own Transactions', 'description' => 'View own parking payment transactions and receipts.'],
        'make_payments' => ['module' => 'driver', 'name' => 'Make Payments', 'description' => 'Initiate parking and reservation payments.'],
        'view_own_notifications' => ['module' => 'driver', 'name' => 'View Own Notifications', 'description' => 'Read and manage own driver notifications.'],
    ];

    /**
     * Canonical Role -> Permissions Matrix.
     *
     * @var array<string, list<string>>
     */
    public const ROLE_PERMISSIONS = [
        self::ROLE_SUPER_ADMIN => [
            'view_platform_dashboard',
            'manage_vendors',
            'manage_all_locations',
            'manage_all_users',
            'manage_platform_iot',
            'manage_subscriptions',
            'manage_billing',
            'manage_platform_settings',
            'manage_api',
            'view_audit_logs',
            'view_vendor_dashboard',
            'manage_vendor_profile',
            'manage_locations',
            'manage_parking_areas',
            'manage_parking_slots',
            'manage_gates',
            'open_gate',
            'manage_parking_rates',
            'view_parking_sessions',
            'manage_parking_sessions',
            'view_transactions',
            'manage_transactions',
            'view_revenue',
            'view_reports',
            'manage_staff',
            'manage_iot_devices',
            'manage_vendor_settings',
            'manage_own_profile',
            'manage_own_vehicles',
            'search_locations',
            'create_reservations',
            'view_own_sessions',
            'view_own_transactions',
            'make_payments',
            'view_own_notifications',
        ],
        self::ROLE_ADMIN_SUPPORT => [
            'view_platform_dashboard',
            'manage_all_users',
            'manage_subscriptions',
            'manage_billing',
            'view_audit_logs',
        ],
        self::ROLE_TECHNICAL_ADMIN => [
            'view_platform_dashboard',
            'manage_all_locations',
            'manage_platform_iot',
            'manage_api',
            'view_audit_logs',
            'open_gate',
            'manage_iot_devices',
        ],
        self::ROLE_VENDOR_OWNER => [
            'view_vendor_dashboard',
            'manage_vendor_profile',
            'manage_locations',
            'manage_parking_areas',
            'manage_parking_slots',
            'manage_gates',
            'open_gate',
            'manage_parking_rates',
            'view_parking_sessions',
            'manage_parking_sessions',
            'view_transactions',
            'manage_transactions',
            'view_revenue',
            'view_reports',
            'manage_staff',
            'manage_iot_devices',
            'manage_vendor_settings',
        ],
        self::ROLE_VENDOR_MANAGER => [
            'view_vendor_dashboard',
            'manage_locations',
            'manage_parking_areas',
            'manage_parking_slots',
            'manage_gates',
            'open_gate',
            'manage_parking_rates',
            'view_parking_sessions',
            'manage_parking_sessions',
            'view_transactions',
            'view_revenue',
            'view_reports',
            'manage_staff',
            'manage_iot_devices',
        ],
        self::ROLE_PARKING_OPERATOR => [
            'view_vendor_dashboard',
            'manage_parking_slots',
            'open_gate',
            'view_parking_sessions',
            'manage_parking_sessions',
            'manage_iot_devices',
        ],
        self::ROLE_FINANCE_STAFF => [
            'view_vendor_dashboard',
            'view_parking_sessions',
            'view_transactions',
            'manage_transactions',
            'view_revenue',
            'view_reports',
        ],
        self::ROLE_DRIVER => [
            'manage_own_profile',
            'manage_own_vehicles',
            'search_locations',
            'create_reservations',
            'view_own_sessions',
            'view_own_transactions',
            'make_payments',
            'view_own_notifications',
        ],
    ];

    /**
     * Backward-compatible mapping from legacy role strings & Phase 2 slugs to canonical slugs.
     *
     * @var array<string, string>
     */
    public const LEGACY_ROLE_MAP = [
        'super_admin' => self::ROLE_SUPER_ADMIN,
        'super administrator' => self::ROLE_SUPER_ADMIN,
        'super admin' => self::ROLE_SUPER_ADMIN,
        'admin_support' => self::ROLE_ADMIN_SUPPORT,
        'platform_support' => self::ROLE_ADMIN_SUPPORT,
        'platform support' => self::ROLE_ADMIN_SUPPORT,
        'technical_admin' => self::ROLE_TECHNICAL_ADMIN,
        'technical admin' => self::ROLE_TECHNICAL_ADMIN,
        'vendor_owner' => self::ROLE_VENDOR_OWNER,
        'tenant_admin' => self::ROLE_VENDOR_OWNER,
        'tenant administrator' => self::ROLE_VENDOR_OWNER,
        'vendor_manager' => self::ROLE_VENDOR_MANAGER,
        'ops_manager' => self::ROLE_VENDOR_MANAGER,
        'operations manager' => self::ROLE_VENDOR_MANAGER,
        'parking_operator' => self::ROLE_PARKING_OPERATOR,
        'field_technician' => self::ROLE_PARKING_OPERATOR,
        'field technician' => self::ROLE_PARKING_OPERATOR,
        'field attendant' => self::ROLE_PARKING_OPERATOR,
        'finance_staff' => self::ROLE_FINANCE_STAFF,
        'finance_manager' => self::ROLE_FINANCE_STAFF,
        'finance manager' => self::ROLE_FINANCE_STAFF,
        'driver' => self::ROLE_DRIVER,
        'registered_driver' => self::ROLE_DRIVER,
        'registered driver' => self::ROLE_DRIVER,
        'corporate fleet driver' => self::ROLE_DRIVER,
    ];

    public static function normalizeRoleSlug(?string $role, ?string $accountType = null): ?string
    {
        $key = strtolower(trim((string) $role));
        if ($key !== '' && isset(self::LEGACY_ROLE_MAP[$key])) {
            return self::LEGACY_ROLE_MAP[$key];
        }

        if ($key !== '' && str_contains($key, 'super admin')) {
            return self::ROLE_SUPER_ADMIN;
        }

        $acct = strtolower(trim((string) $accountType));

        return match ($acct) {
            'super admin' => self::ROLE_SUPER_ADMIN,
            'vendor staff', 'vendor' => self::ROLE_VENDOR_OWNER,
            'driver' => self::ROLE_DRIVER,
            default => null,
        };
    }

    /**
     * @return list<string>
     */
    public static function permissionsForRole(string $slug): array
    {
        $normalized = self::normalizeRoleSlug($slug) ?? $slug;

        return self::ROLE_PERMISSIONS[$normalized] ?? [];
    }

    public static function isPlatformRole(string $slug): bool
    {
        $normalized = self::normalizeRoleSlug($slug) ?? $slug;

        return (self::ROLES[$normalized]['scope'] ?? null) === 'platform';
    }

    public static function isVendorRole(string $slug): bool
    {
        $normalized = self::normalizeRoleSlug($slug) ?? $slug;

        return (self::ROLES[$normalized]['scope'] ?? null) === 'vendor';
    }

    public static function isDriverRole(string $slug): bool
    {
        $normalized = self::normalizeRoleSlug($slug) ?? $slug;

        return (self::ROLES[$normalized]['scope'] ?? null) === 'driver';
    }
}
