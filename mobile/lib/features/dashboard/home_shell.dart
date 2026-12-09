import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../core/security/permission_guard.dart';
import '../../shared/widgets/common_widgets.dart';
import '../anpr/anpr_monitoring_screen.dart';
import '../auth/auth_provider.dart';
import '../auth/settings_provider.dart';
import '../devices/device_list_screen.dart';
import '../gates/gate_monitoring_screen.dart';
import '../notifications/notifications_screen.dart';
import '../parking/parking_sessions_screen.dart';
import '../payments/payments_screen.dart';
import '../profile/profile_screen.dart';
import '../reservations/location_map_screen.dart';
import '../reservations/reservations_screen.dart';
import '../technician/technician_mode_screen.dart';
import '../vehicles/vehicles_screen.dart';
import 'admin_dashboard_screen.dart';
import 'driver_dashboard_screen.dart';

class HomeShellScope extends InheritedWidget {
  final ValueChanged<String> onSelectDestination;

  const HomeShellScope({
    super.key,
    required this.onSelectDestination,
    required super.child,
  });

  static HomeShellScope? maybeOf(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<HomeShellScope>();

  @override
  bool updateShouldNotify(covariant HomeShellScope oldWidget) => false;
}

class _NavDestinationItem {
  final String id;
  final String label;
  final IconData icon;
  final Widget Function() builder;

  const _NavDestinationItem({
    required this.id,
    required this.label,
    required this.icon,
    required this.builder,
  });
}

class HomeShell extends StatefulWidget {
  final String? initialDestinationId;
  const HomeShell({super.key, this.initialDestinationId});

  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  String? _selectedId;

  @override
  void initState() {
    super.initState();
    _selectedId = widget.initialDestinationId;
  }

  void _selectDestination(String id) {
    if (_selectedId != id) {
      setState(() => _selectedId = id);
    }
  }

  List<_NavDestinationItem> _buildDestinations(AuthProvider auth) {
    final user = auth.user;
    final items = <_NavDestinationItem>[];
    final isOps = PermissionGuard.isOperationalRole(user);

    items.add(_NavDestinationItem(
      id: 'dashboard',
      label: 'Dashboard',
      icon: Icons.dashboard_outlined,
      builder: () => isOps ? const AdminDashboardScreen() : const DriverDashboardScreen(),
    ));

    if (PermissionGuard.canAccessDevices(user)) {
      items.add(_NavDestinationItem(
        id: 'devices',
        label: 'Perangkat IoT',
        icon: Icons.memory,
        builder: () => const DeviceListScreen(),
      ));
    }

    if (PermissionGuard.canAccessGates(user)) {
      items.add(_NavDestinationItem(
        id: 'gates',
        label: 'Gerbang',
        icon: Icons.sensor_door_outlined,
        builder: () => const GateMonitoringScreen(),
      ));
    }

    if (PermissionGuard.canAccessAnpr(user)) {
      items.add(_NavDestinationItem(
        id: 'anpr',
        label: 'ANPR',
        icon: Icons.camera_alt_outlined,
        builder: () => const AnprMonitoringScreen(),
      ));
    }

    if (PermissionGuard.canAccessTechnicianMode(user)) {
      items.add(_NavDestinationItem(
        id: 'technician',
        label: 'Mode Teknisi',
        icon: Icons.build_circle_outlined,
        builder: () => const TechnicianModeScreen(),
      ));
    }

    if (!isOps && PermissionGuard.canManageVehicles(user)) {
      items.add(_NavDestinationItem(
        id: 'vehicles',
        label: 'Kendaraan',
        icon: Icons.directions_car_outlined,
        builder: () => const VehiclesScreen(),
      ));
    }

    if (!isOps && PermissionGuard.canViewSessions(user)) {
      items.add(_NavDestinationItem(
        id: 'parking',
        label: 'Parkir',
        icon: Icons.local_parking,
        builder: () => const ParkingSessionsScreen(),
      ));
    }

    if (PermissionGuard.canUseReservations(user) && !isOps) {
      items.add(_NavDestinationItem(
        id: 'locations',
        label: 'Peta & Lokasi',
        icon: Icons.map_outlined,
        builder: () => const LocationMapScreen(),
      ));
      items.add(_NavDestinationItem(
        id: 'reservations',
        label: 'Reservasi',
        icon: Icons.event_available_outlined,
        builder: () => const ReservationsScreen(),
      ));
    }

    if (PermissionGuard.canViewPayments(user)) {
      items.add(_NavDestinationItem(
        id: 'payments',
        label: 'Pembayaran',
        icon: Icons.receipt_long_outlined,
        builder: () => const PaymentsScreen(),
      ));
    }

    items.add(_NavDestinationItem(
      id: 'notifications',
      label: 'Notifikasi',
      icon: Icons.notifications_outlined,
      builder: () => const NotificationsScreen(),
    ));

    items.add(_NavDestinationItem(
      id: 'profile',
      label: 'Profil',
      icon: Icons.person_outline,
      builder: () => const ProfileScreen(),
    ));

    return items;
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final settings = context.watch<SettingsProvider>();
    final items = _buildDestinations(auth);
    final activeIndex = items.indexWhere((e) => e.id == _selectedId);
    final currentIdx = activeIndex >= 0 ? activeIndex : 0;
    final current = items[currentIdx];
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final muted = isDark ? const Color(0xFF94A3B8) : const Color(0xFF475569);

    // Material 3 NavigationBar displays up to 5 primary destinations cleanly; remaining via Drawer
    final bottomItems = items.take(4).toList();
    if (!bottomItems.any((e) => e.id == 'notifications')) {
      final notif = items.where((e) => e.id == 'notifications').firstOrNull;
      if (notif != null && bottomItems.length < 5) bottomItems.add(notif);
    }

    final bottomSelected = bottomItems.indexWhere((e) => e.id == current.id);

    return HomeShellScope(
      onSelectDestination: _selectDestination,
      child: Scaffold(
        appBar: AppBar(
          title: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(current.label, style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800)),
              Text(
                '${auth.user?.name ?? ""} • ${auth.user?.role ?? ""}',
                style: TextStyle(fontSize: 11, color: muted, fontWeight: FontWeight.w500),
              ),
            ],
          ),
          actions: [
            IconButton(
              tooltip: settings.isDarkMode ? 'Mode Terang' : 'Mode Gelap',
              onPressed: () => settings.toggleTheme(!settings.isDarkMode),
              icon: Icon(
                settings.isDarkMode ? Icons.light_mode_outlined : Icons.dark_mode_outlined,
              ),
            ),
          ],
        ),
        drawer: Drawer(
          child: SafeArea(
            child: Column(
              children: [
                Container(
                  margin: const EdgeInsets.all(14),
                  padding: const EdgeInsets.all(16),
                  decoration: BoxDecoration(
                    borderRadius: BorderRadius.circular(18),
                    gradient: const LinearGradient(
                      begin: Alignment.topLeft,
                      end: Alignment.bottomRight,
                      colors: [Color(0xFF0F172A), Color(0xFF1E3A8A)],
                    ),
                  ),
                  child: Row(
                    children: [
                      Container(
                        width: 46,
                        height: 46,
                        padding: const EdgeInsets.all(4),
                        decoration: BoxDecoration(
                          color: Colors.white.withValues(alpha: 0.12),
                          borderRadius: BorderRadius.circular(14),
                        ),
                        child: Image.asset(
                          'assets/animations/splash/frame_12.png',
                          fit: BoxFit.contain,
                          errorBuilder: (_, _, _) => const Center(
                            child: Text(
                              'NP',
                              style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold),
                            ),
                          ),
                        ),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              auth.user?.name ?? '',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(
                                color: Colors.white,
                                fontWeight: FontWeight.w800,
                                fontSize: 15,
                              ),
                            ),
                            const SizedBox(height: 2),
                            Text(
                              auth.user?.role ?? '',
                              style: const TextStyle(
                                color: Color(0xFFBAE6FD),
                                fontSize: 12,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
                Expanded(
                  child: ListView(
                    padding: const EdgeInsets.symmetric(horizontal: 10),
                    children: items
                        .map((item) => ListTile(
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                              leading: Icon(item.icon),
                              title: Text(
                                item.label,
                                style: TextStyle(
                                  fontWeight: item.id == current.id ? FontWeight.w700 : FontWeight.w500,
                                ),
                              ),
                              selected: item.id == current.id,
                              onTap: () {
                                _selectDestination(item.id);
                                Navigator.of(context).pop();
                              },
                            ))
                        .toList(),
                  ),
                ),
              ],
            ),
          ),
        ),
        body: Column(
          children: [
            if (auth.isOffline) const OfflineBanner(),
            Expanded(
              child: AnimatedSwitcher(
                duration: const Duration(milliseconds: 240),
                switchInCurve: Curves.easeOutCubic,
                switchOutCurve: Curves.easeInCubic,
                transitionBuilder: (child, anim) => FadeTransition(
                  opacity: anim,
                  child: SlideTransition(
                    position: Tween<Offset>(
                      begin: const Offset(0, 0.025),
                      end: Offset.zero,
                    ).animate(anim),
                    child: child,
                  ),
                ),
                child: KeyedSubtree(
                  key: ValueKey<String>(current.id),
                  child: current.builder(),
                ),
              ),
            ),
          ],
        ),
        bottomNavigationBar: bottomItems.length >= 2
            ? NavigationBar(
                selectedIndex: bottomSelected >= 0 ? bottomSelected : 0,
                onDestinationSelected: (idx) {
                  _selectDestination(bottomItems[idx].id);
                },
                destinations: bottomItems
                    .map((e) => NavigationDestination(icon: Icon(e.icon), label: e.label))
                    .toList(),
              )
            : null,
      ),
    );
  }
}
