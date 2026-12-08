import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../core/network/api_client.dart';
import '../../core/security/permission_guard.dart';
import '../../shared/models/models.dart';
import '../../shared/services/gate_service.dart';
import '../../shared/widgets/common_widgets.dart';
import '../auth/auth_provider.dart';

class GateMonitoringScreen extends StatefulWidget {
  const GateMonitoringScreen({super.key});

  @override
  State<GateMonitoringScreen> createState() => _GateMonitoringScreenState();
}

class _GateMonitoringScreenState extends State<GateMonitoringScreen> {
  List<GateControlModel> _gates = const [];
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
      final list = await GateService(client).listGates();
      if (mounted) setState(() => _gates = list);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _confirmAndSendCommand(GateControlModel gate, String command) async {
    final reasonCtrl = TextEditingController();
    bool safetyAck = false;

    final confirmed = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setModalState) => AlertDialog(
          title: Text(command == 'OPEN_GATE' ? 'Konfirmasi Open Gate' : 'Konfirmasi Close Gate'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text('Gerbang: ${gate.gateName} (${gate.gateCode})', style: const TextStyle(fontSize: 12)),
              const SizedBox(height: 12),
              TextField(
                key: const Key('gate-reason-input'),
                controller: reasonCtrl,
                decoration: const InputDecoration(
                  labelText: 'Alasan Tindakan Manual (Wajib)',
                  border: OutlineInputBorder(),
                ),
                maxLines: 2,
              ),
              const SizedBox(height: 8),
              CheckboxListTile(
                contentPadding: EdgeInsets.zero,
                value: safetyAck,
                onChanged: (v) => setModalState(() => safetyAck = v ?? false),
                title: const Text('Saya memastikan area palang gerbang aman.', style: TextStyle(fontSize: 12)),
              ),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: const Text('Batal')),
            FilledButton(
              key: const Key('gate-confirm-submit'),
              onPressed: () {
                if (reasonCtrl.text.trim().length < 4 || !safetyAck) return;
                Navigator.of(ctx).pop(true);
              },
              child: const Text('Kirim Perintah'),
            ),
          ],
        ),
      ),
    );

    if (confirmed != true || !mounted) return;

    try {
      final cmd = await GateService(context.read<ApiClient>()).issueManualCommand(
        gateId: gate.id,
        command: command,
        reason: reasonCtrl.text.trim(),
        safetyAcknowledged: true,
      );
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text('Perintah ${cmd.commandType} dikirim (status: ${cmd.status}). Menunggu eksekusi ESP32.'),
          ),
        );
        await _load();
      }
    } on ApiException catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final canControl = PermissionGuard.canControlGate(auth.user) && !auth.isOffline;

    if (_loading && _gates.isEmpty) return const Center(child: CircularProgressIndicator());
    if (_error != null && _gates.isEmpty) return ErrorStateView(message: _error!, onRetry: _load);
    if (_gates.isEmpty) {
      return const EmptyStateView(
        title: 'Belum Ada Gerbang Parkir',
        subtitle: 'Data gerbang akan muncul setelah vendor mendaftarkan lokasi dan gerbang.',
      );
    }

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView.builder(
        padding: const EdgeInsets.all(16),
        itemCount: _gates.length,
        itemBuilder: (context, idx) {
          final g = _gates[idx];
          return Card(
            child: Padding(
              padding: const EdgeInsets.all(14),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text('${g.gateName} (${g.gateCode})', style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 14)),
                            Text('${g.locationName ?? "—"} • ${g.direction.toUpperCase()}', style: const TextStyle(fontSize: 12, color: Colors.grey)),
                          ],
                        ),
                      ),
                      StatusPill(status: g.operationalStatus),
                    ],
                  ),
                  const SizedBox(height: 10),
                  Wrap(
                    spacing: 6,
                    runSpacing: 6,
                    children: [
                      Chip(label: Text('ESP32: ${g.esp32Status}', style: const TextStyle(fontSize: 11))),
                      Chip(label: Text('Servo: ${g.servoStatus}', style: const TextStyle(fontSize: 11))),
                      Chip(label: Text('Kamera: ${g.cameraStatus}', style: const TextStyle(fontSize: 11))),
                      Chip(label: Text('Sensor: ${g.sensorStatus}', style: const TextStyle(fontSize: 11))),
                    ],
                  ),
                  const SizedBox(height: 8),
                  Text(
                    g.latestCommand != null
                        ? 'Perintah Terakhir: ${g.latestCommand!.commandType} (${g.latestCommand!.status})'
                        : 'Belum ada perintah gerbang.',
                    style: const TextStyle(fontSize: 12),
                  ),
                  if (PermissionGuard.canControlGate(auth.user)) ...[
                    const SizedBox(height: 10),
                    Row(
                      children: [
                        Expanded(
                          child: FilledButton.icon(
                            onPressed: canControl ? () => _confirmAndSendCommand(g, 'OPEN_GATE') : null,
                            icon: const Icon(Icons.lock_open, size: 16),
                            label: const Text('Open Gate'),
                          ),
                        ),
                        const SizedBox(width: 8),
                        Expanded(
                          child: OutlinedButton.icon(
                            onPressed: canControl ? () => _confirmAndSendCommand(g, 'CLOSE_GATE') : null,
                            icon: const Icon(Icons.lock_outline, size: 16),
                            label: const Text('Close Gate'),
                          ),
                        ),
                      ],
                    ),
                  ],
                ],
              ),
            ),
          );
        },
      ),
    );
  }
}
