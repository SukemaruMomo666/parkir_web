import type { AuthUser, NavSectionId } from '../types';

export function isSuperAdmin(user: AuthUser | null): boolean {
  if (!user) return false;
  return (
    user.roles.includes('super_admin') ||
    user.role.toLowerCase() === 'super admin'
  );
}

export function isControlCenterEligible(user: AuthUser | null): boolean {
  if (!user) return false;
  if (isSuperAdmin(user)) return true;

  const allowedRoleSlugs = [
    'super_admin',
    'admin_support',
    'technical_admin',
    'vendor_owner',
    'vendor_manager',
    'parking_operator',
  ];

  const hasEligibleRole = user.roles.some((slug) => allowedRoleSlugs.includes(slug));
  const hasOperationalPerm = hasAnyPermission(user, [
    'view_platform_dashboard',
    'manage_platform_iot',
    'manage_iot_devices',
    'manage_gates',
    'open_gate',
    'manage_api',
    'view_audit_logs',
  ]);

  // Pure driver accounts without operational control roles/permissions are rejected.
  return hasEligibleRole || hasOperationalPerm;
}

export function hasPermission(user: AuthUser | null, permission: string): boolean {
  if (!user) return false;
  if (isSuperAdmin(user)) return true;
  return user.permissions.includes(permission);
}

export function hasAnyPermission(user: AuthUser | null, permissions: string[]): boolean {
  if (!user) return false;
  if (isSuperAdmin(user)) return true;
  return permissions.some((perm) => user.permissions.includes(perm));
}

export function canControlGate(user: AuthUser | null): boolean {
  return hasAnyPermission(user, ['open_gate']);
}

export function canReviewAnpr(user: AuthUser | null): boolean {
  return hasAnyPermission(user, [
    'manage_iot_devices',
    'manage_gates',
    'manage_parking_sessions',
    'open_gate',
    'manage_platform_iot',
  ]);
}

export function canManageIntegrations(user: AuthUser | null): boolean {
  return hasAnyPermission(user, [
    'manage_vendors',
    'manage_vendor_settings',
    'manage_api',
  ]);
}

export function canAddTechnicianNotes(user: AuthUser | null): boolean {
  return hasAnyPermission(user, ['manage_iot_devices', 'manage_platform_iot']);
}

export const SECTION_PERMISSIONS: Record<NavSectionId, string[]> = {
  overview: ['view_platform_dashboard', 'view_vendor_dashboard', 'manage_platform_iot', 'manage_iot_devices'],
  devices: ['manage_iot_devices', 'manage_platform_iot'],
  gates: ['manage_gates', 'open_gate', 'manage_platform_iot', 'manage_iot_devices', 'view_platform_dashboard', 'view_vendor_dashboard'],
  anpr: ['manage_iot_devices', 'manage_gates', 'manage_parking_sessions', 'view_parking_sessions', 'manage_platform_iot'],
  network: ['manage_platform_iot', 'manage_iot_devices', 'manage_api', 'view_platform_dashboard', 'view_vendor_dashboard'],
  integrations: ['view_platform_dashboard', 'manage_vendors', 'manage_vendor_settings', 'manage_api'],
  'api-monitor': ['view_platform_dashboard', 'manage_api', 'view_audit_logs', 'manage_platform_iot', 'manage_iot_devices'],
  'event-logs': ['view_platform_dashboard', 'view_vendor_dashboard', 'view_audit_logs', 'manage_platform_iot', 'manage_iot_devices'],
  'remote-support': ['manage_iot_devices', 'manage_platform_iot'],
  settings: [],
};

export function canAccessSection(user: AuthUser | null, section: NavSectionId): boolean {
  if (!user) return false;
  if (section === 'settings') return true;
  const required = SECTION_PERMISSIONS[section];
  if (!required.length) return true;
  return hasAnyPermission(user, required);
}
