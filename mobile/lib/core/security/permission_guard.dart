import '../../shared/models/models.dart';

class PermissionGuard {
  static const Set<String> backendRoles = {
    'super_admin',
    'admin_support',
    'technical_admin',
    'vendor_owner',
    'vendor_manager',
    'parking_operator',
    'finance_staff',
    'driver',
  };

  static bool isSuperAdmin(AuthUser? user) {
    if (user == null) return false;
    return user.roles.contains('super_admin') ||
        user.role.toLowerCase() == 'super admin';
  }

  static bool hasPermission(AuthUser? user, String permission) {
    if (user == null) return false;
    if (isSuperAdmin(user)) return true;
    return user.permissions.contains(permission);
  }

  static bool hasAny(AuthUser? user, List<String> permissions) {
    if (user == null) return false;
    if (isSuperAdmin(user)) return true;
    return permissions.any((p) => user.permissions.contains(p));
  }

  static bool isOperationalRole(AuthUser? user) {
    if (user == null) return false;
    if (isSuperAdmin(user)) return true;
    const opsRoles = {
      'admin_support',
      'technical_admin',
      'vendor_owner',
      'vendor_manager',
      'parking_operator',
      'finance_staff',
    };
    return user.roles.any(opsRoles.contains) ||
        hasAny(user, const [
          'view_platform_dashboard',
          'view_vendor_dashboard',
          'manage_iot_devices',
          'manage_platform_iot',
          'manage_gates',
          'open_gate',
        ]);
  }

  static bool canAccessDevices(AuthUser? user) =>
      hasAny(user, const ['manage_iot_devices', 'manage_platform_iot']);

  static bool canAccessGates(AuthUser? user) => hasAny(user, const [
        'view_platform_dashboard',
        'view_vendor_dashboard',
        'manage_gates',
        'open_gate',
        'manage_platform_iot',
        'manage_iot_devices',
      ]);

  static bool canControlGate(AuthUser? user) => hasAny(user, const ['open_gate']);

  static bool canAccessAnpr(AuthUser? user) => hasAny(user, const [
        'view_parking_sessions',
        'manage_parking_sessions',
        'manage_iot_devices',
        'manage_gates',
        'manage_platform_iot',
      ]);

  static bool canReviewAnpr(AuthUser? user) => hasAny(user, const [
        'manage_iot_devices',
        'manage_gates',
        'manage_parking_sessions',
        'open_gate',
        'manage_platform_iot',
      ]);

  static bool canAccessTechnicianMode(AuthUser? user) =>
      hasAny(user, const ['manage_iot_devices', 'manage_platform_iot']);

  static bool canManageVehicles(AuthUser? user) =>
      hasAny(user, const ['manage_own_vehicles']);

  static bool canViewSessions(AuthUser? user) => hasAny(user, const [
        'view_own_sessions',
        'view_parking_sessions',
        'manage_parking_sessions',
      ]);

  static bool canUseReservations(AuthUser? user) => hasAny(user, const [
        'search_locations',
        'create_reservations',
        'view_own_sessions',
        'view_parking_sessions',
        'manage_parking_sessions',
      ]);

  static bool canViewPayments(AuthUser? user) => hasAny(user, const [
        'view_own_transactions',
        'make_payments',
        'view_transactions',
        'manage_transactions',
      ]);
}
