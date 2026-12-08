import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../core/network/api_client.dart';
import '../../core/utils/formatters.dart';
import '../../shared/models/models.dart';
import '../../shared/services/parking_service.dart';
import '../../shared/widgets/common_widgets.dart';

class ParkingSessionsScreen extends StatefulWidget {
  const ParkingSessionsScreen({super.key});

  @override
  State<ParkingSessionsScreen> createState() => _ParkingSessionsScreenState();
}

class _ParkingSessionsScreenState extends State<ParkingSessionsScreen> {
  List<ParkingSessionModel> _active = const [];
  List<ParkingSessionModel> _history = const [];
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final svc = ParkingService(context.read<ApiClient>());
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final active = await svc.listActiveSessions();
      final history = await svc.listDriverSessionHistory();
      if (mounted) {
        setState(() {
          _active = active;
          _history = history;
        });
      }
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _showEstimate(ParkingSessionModel session) async {
    try {
      final est = await ParkingService(context.read<ApiClient>()).estimateSessionFee(session.id);
      if (!mounted) return;
      showDialog<void>(
        context: context,
        builder: (_) => AlertDialog(
          title: Text('Detail Sesi ${session.sessionCode}'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text('Plat: ${session.plateNumber}'),
              Text('Lokasi: ${session.locationName ?? "—"}'),
              Text('Masuk: ${Formatters.dateTime(session.enteredAt)}'),
              Text('Estimasi Tarif Backend: ${Formatters.currency((est["total_fee"] as num?) ?? session.totalFee)}'),
              const SizedBox(height: 6),
              const Text('Catatan: Perhitungan tarif final ditentukan sepenuhnya oleh Laravel Pricing Engine.', style: TextStyle(fontSize: 11, color: Colors.grey)),
            ],
          ),
          actions: [TextButton(onPressed: () => Navigator.pop(context), child: const Text('Tutup'))],
        ),
      );
    } on ApiException catch (e) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading && _active.isEmpty && _history.isEmpty) return const Center(child: CircularProgressIndicator());
    if (_error != null && _active.isEmpty && _history.isEmpty) return ErrorStateView(message: _error!, onRetry: _load);
    if (_active.isEmpty && _history.isEmpty) {
      return const EmptyStateView(title: 'Belum Ada Sesi Parkir', subtitle: 'Riwayat masuk dan keluar kendaraan Anda akan tampil di sini.');
    }

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          if (_active.isNotEmpty) ...[
            const Text('Sesi Parkir Aktif', style: TextStyle(fontWeight: FontWeight.w800)),
            const SizedBox(height: 8),
            ..._active.map((s) => Card(
                  child: ListTile(
                    title: Text('${s.plateNumber} • ${s.sessionCode}', style: const TextStyle(fontWeight: FontWeight.w700)),
                    subtitle: Text('${s.locationName ?? "—"} • Masuk: ${Formatters.dateTime(s.enteredAt)}'),
                    trailing: StatusPill(status: s.status),
                    onTap: () => _showEstimate(s),
                  ),
                )),
            const SizedBox(height: 16),
          ],
          const Text('Riwayat Parkir', style: TextStyle(fontWeight: FontWeight.w800)),
          const SizedBox(height: 8),
          if (_history.isEmpty)
            const Card(child: Padding(padding: EdgeInsets.all(14), child: Text('Belum ada riwayat sesi selesai.')))
          else
            ..._history.map((s) => Card(
                  child: ListTile(
                    title: Text('${s.plateNumber} • ${Formatters.currency(s.totalFee)}', style: const TextStyle(fontWeight: FontWeight.w700)),
                    subtitle: Text('${s.locationName ?? "—"} • ${Formatters.dateTime(s.enteredAt)}'),
                    trailing: StatusPill(status: s.paymentStatus),
                    onTap: () => _showEstimate(s),
                  ),
                )),
        ],
      ),
    );
  }
}
