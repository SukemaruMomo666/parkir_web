import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../core/network/api_client.dart';
import '../../core/utils/formatters.dart';
import '../../shared/models/models.dart';
import '../../shared/services/dashboard_service.dart';
import '../../shared/services/notification_service.dart';
import '../../shared/services/parking_service.dart';
import '../../shared/widgets/common_widgets.dart';

class AdminDashboardScreen extends StatefulWidget {
  const AdminDashboardScreen({super.key});

  @override
  State<AdminDashboardScreen> createState() => _AdminDashboardScreenState();
}

class _AdminDashboardScreenState extends State<AdminDashboardScreen> {
  OverviewData? _overview;
  List<AppNotificationModel> _alerts = const [];
  List<ParkingSessionModel> _activeSessions = const [];
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final client = context.read<ApiClient>();
    setState(() {
      _loading = true;
      _error = null;
    });

    try {
      final overview = await DashboardService(client).fetchAdminOverview();
      List<AppNotificationModel> alerts = const [];
      try {
        alerts = await NotificationService(client).listNotifications();
      } catch (_) {}
      List<ParkingSessionModel> sessions = const [];
      try {
        sessions = await ParkingService(client).listActiveSessions();
      } catch (_) {}

      if (mounted) {
        setState(() {
          _overview = overview;
          _alerts = alerts.where((n) => n.priority == 'critical' || n.priority == 'warning').take(5).toList();
          _activeSessions = sessions.take(5).toList();
        });
      }
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading && _overview == null) {
      return const Center(child: CircularProgressIndicator());
    }
    if (_error != null && _overview == null) {
      return ErrorStateView(message: _error!, onRetry: _load);
    }

    final kpis = _overview?.kpis;
    if (kpis == null) {
      return const EmptyStateView(
        title: 'Belum Ada Data Dashboard',
        subtitle: 'Data ringkasan operasional belum tersedia dari backend Laravel.',
      );
    }

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          GridView.count(
            crossAxisCount: MediaQuery.of(context).size.width > 640 ? 4 : 2,
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            mainAxisSpacing: 10,
            crossAxisSpacing: 10,
            childAspectRatio: 1.45,
            children: [
              KpiCard(title: 'Total Lokasi', value: '${kpis.totalLocations}', icon: Icons.location_on_outlined),
              KpiCard(title: 'Total Gerbang', value: '${kpis.totalGates}', icon: Icons.sensor_door_outlined),
              KpiCard(title: 'Perangkat IoT', value: '${kpis.totalDevices}', icon: Icons.memory),
              KpiCard(
                title: 'Perangkat Online',
                value: '${kpis.devicesOnline}',
                icon: Icons.wifi,
                accent: const Color(0xFF10B981),
              ),
              KpiCard(
                title: 'Perangkat Offline',
                value: '${kpis.devicesOffline}',
                icon: Icons.wifi_off,
                accent: const Color(0xFFEF4444),
              ),
              KpiCard(title: 'Kendaraan Parkir', value: '${kpis.activeVehiclesParked}', icon: Icons.directions_car),
              KpiCard(
                title: 'Gangguan / Error 24j',
                value: '${kpis.systemErrors24h}',
                icon: Icons.warning_amber_rounded,
                accent: const Color(0xFFF59E0B),
              ),
              KpiCard(
                title: 'Gerbang Bermasalah',
                value: '${kpis.gatesFaulty}',
                icon: Icons.report_problem_outlined,
                accent: const Color(0xFFEF4444),
              ),
            ],
          ),
          const SizedBox(height: 18),
          Text(
            'Aktivitas Kendaraan Masuk / Keluar (${_activeSessions.length} Aktif)',
            style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700),
          ),
          const SizedBox(height: 8),
          if (_activeSessions.isEmpty)
            const Card(child: Padding(padding: EdgeInsets.all(14), child: Text('Belum ada sesi kendaraan aktif.')))
          else
            ..._activeSessions.map((s) => Card(
                  child: ListTile(
                    title: Text('${s.plateNumber} (${s.sessionCode})', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
                    subtitle: Text('${s.locationName ?? 'Lokasi'} • Masuk: ${Formatters.relativeTime(s.enteredAt)}', style: const TextStyle(fontSize: 12)),
                    trailing: StatusPill(status: s.status),
                  ),
                )),
          const SizedBox(height: 16),
          Text(
            'Notifikasi Penting & Gangguan Terbaru',
            style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700),
          ),
          const SizedBox(height: 8),
          if (_alerts.isEmpty && (_overview?.recentActivities.isEmpty ?? true))
            const Card(child: Padding(padding: EdgeInsets.all(14), child: Text('Tidak ada gangguan perangkat atau notifikasi kritis.')))
          else
            ...(_alerts.isNotEmpty
                ? _alerts.map((n) => Card(
                      child: ListTile(
                        title: Text(n.title, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
                        subtitle: Text(n.message, style: const TextStyle(fontSize: 12)),
                        trailing: StatusPill(status: n.priority),
                      ),
                    ))
                : _overview!.recentActivities.take(5).map((a) => Card(
                      child: ListTile(
                        title: Text(a.type, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
                        subtitle: Text(a.summary, style: const TextStyle(fontSize: 12)),
                        trailing: StatusPill(status: a.severity),
                      ),
                    ))),
        ],
      ),
    );
  }
}
