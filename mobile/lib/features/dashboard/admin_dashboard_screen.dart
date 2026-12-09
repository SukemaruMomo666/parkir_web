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
      return const Center(child: NusaPark3DLoader(label: 'Memuat pusat kontrol operasional...'));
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

    final isDark = Theme.of(context).brightness == Brightness.dark;
    final muted = isDark ? const Color(0xFF94A3B8) : const Color(0xFF475569);

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          GridView.count(
            crossAxisCount: MediaQuery.of(context).size.width > 640 ? 4 : 2,
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            mainAxisSpacing: 8,
            crossAxisSpacing: 10,
            childAspectRatio: 1.45,
            children: [
              StaggeredFadeSlide(index: 0, child: KpiCard(title: 'Total Lokasi', value: '${kpis.totalLocations}', icon: Icons.location_on_outlined)),
              StaggeredFadeSlide(index: 1, child: KpiCard(title: 'Total Gerbang', value: '${kpis.totalGates}', icon: Icons.sensor_door_outlined)),
              StaggeredFadeSlide(index: 2, child: KpiCard(title: 'Perangkat IoT', value: '${kpis.totalDevices}', icon: Icons.memory)),
              StaggeredFadeSlide(
                index: 3,
                child: KpiCard(
                  title: 'Perangkat Online',
                  value: '${kpis.devicesOnline}',
                  icon: Icons.wifi,
                  accent: const Color(0xFF10B981),
                ),
              ),
              StaggeredFadeSlide(
                index: 4,
                child: KpiCard(
                  title: 'Perangkat Offline',
                  value: '${kpis.devicesOffline}',
                  icon: Icons.wifi_off,
                  accent: const Color(0xFFEF4444),
                ),
              ),
              StaggeredFadeSlide(index: 5, child: KpiCard(title: 'Kendaraan Parkir', value: '${kpis.activeVehiclesParked}', icon: Icons.directions_car)),
              StaggeredFadeSlide(
                index: 6,
                child: KpiCard(
                  title: 'Gangguan / Error 24j',
                  value: '${kpis.systemErrors24h}',
                  icon: Icons.warning_amber_rounded,
                  accent: const Color(0xFFF59E0B),
                ),
              ),
              StaggeredFadeSlide(
                index: 7,
                child: KpiCard(
                  title: 'Gerbang Bermasalah',
                  value: '${kpis.gatesFaulty}',
                  icon: Icons.report_problem_outlined,
                  accent: const Color(0xFFEF4444),
                ),
              ),
            ],
          ),
          const SizedBox(height: 16),
          Text(
            'Aktivitas Kendaraan Masuk / Keluar (${_activeSessions.length} Aktif)',
            style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w800),
          ),
          const SizedBox(height: 8),
          if (_activeSessions.isEmpty)
            InteractiveGlassCard(child: Text('Belum ada sesi kendaraan aktif.', style: TextStyle(color: muted)))
          else
            ..._activeSessions.map((s) => InteractiveGlassCard(
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                  child: Row(
                    children: [
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text('${s.plateNumber} (${s.sessionCode})', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
                            Text('${s.locationName ?? 'Lokasi'} • Masuk: ${Formatters.relativeTime(s.enteredAt)}', style: TextStyle(fontSize: 12, color: muted)),
                          ],
                        ),
                      ),
                      StatusPill(status: s.status),
                    ],
                  ),
                )),
          const SizedBox(height: 14),
          Text(
            'Notifikasi Penting & Gangguan Terbaru',
            style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w800),
          ),
          const SizedBox(height: 8),
          if (_alerts.isEmpty && (_overview?.recentActivities.isEmpty ?? true))
            InteractiveGlassCard(child: Text('Tidak ada gangguan perangkat atau notifikasi kritis.', style: TextStyle(color: muted)))
          else
            ...(_alerts.isNotEmpty
                ? _alerts.map((n) => InteractiveGlassCard(
                      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                      child: Row(
                        children: [
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(n.title, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
                                Text(n.message, style: TextStyle(fontSize: 12, color: muted)),
                              ],
                            ),
                          ),
                          const SizedBox(width: 8),
                          StatusPill(status: n.priority),
                        ],
                      ),
                    ))
                : _overview!.recentActivities.take(5).map((a) => InteractiveGlassCard(
                      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                      child: Row(
                        children: [
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(a.type, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
                                Text(a.summary, style: TextStyle(fontSize: 12, color: muted)),
                              ],
                            ),
                          ),
                          const SizedBox(width: 8),
                          StatusPill(status: a.severity),
                        ],
                      ),
                    ))),
        ],
      ),
    );
  }
}
