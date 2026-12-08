import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../core/security/permission_guard.dart';
import '../../shared/widgets/common_widgets.dart';
import '../anpr/anpr_monitoring_screen.dart';
import '../auth/auth_provider.dart';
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
    final items = _buildDestinations(auth);
    final activeIndex = items.indexWhere((e) => e.id == _selectedId);
    final currentIdx = activeIndex >= 0 ? activeIndex : 0;
    final current = items[currentIdx];

    // Material 3 NavigationBar displays up to 5 primary destinations cleanly; remaining via Drawer
    final bottomItems = items.take(4).toList();
    if (!bottomItems.any((e) => e.id == 'notifications')) {
      final notif = items.where((e) => e.id == 'notifications').firstOrNull;
      if (notif != null && bottomItems.length < 5) bottomItems.add(notif);
    }

    final bottomSelected = bottomItems.indexWhere((e) => e.id == current.id);

    return Scaffold(
      appBar: AppBar(
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(current.label, style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800)),
            Text(
              '${auth.user?.name ?? ""} • ${auth.user?.role ?? ""}',
              style: const TextStyle(fontSize: 11, color: Colors.grey),
            ),
          ],
        ),
      ),
      drawer: Drawer(
        child: SafeArea(
          child: Column(
            children: [
              ListTile(
                leading: const CircleAvatar(
                  backgroundColor: Color(0xFF2563EB),
                  child: Text('NP', style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold)),
                ),
                title: Text(auth.user?.name ?? '', style: const TextStyle(fontWeight: FontWeight.bold)),
                subtitle: Text(auth.user?.role ?? ''),
              ),
              const Divider(),
              Expanded(
                child: ListView(
                  children: items
                      .map((item) => ListTile(
                            leading: Icon(item.icon),
                            title: Text(item.label),
                            selected: item.id == current.id,
                            onTap: () {
                              setState(() => _selectedId = item.id);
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
          Expanded(child: current.builder()),
        ],
      ),
      bottomNavigationBar: bottomItems.length >= 2
          ? NavigationBar(
              selectedIndex: bottomSelected >= 0 ? bottomSelected : 0,
              onDestinationSelected: (idx) {
                setState(() => _selectedId = bottomItems[idx].id);
              },
              destinations: bottomItems
                  .map((e) => NavigationDestination(icon: Icon(e.icon), label: e.label))
                  .toList(),
            )
          : null,
    );
  }
}
