import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../core/network/api_client.dart';
import '../../core/utils/formatters.dart';
import '../../shared/models/models.dart';
import '../../shared/services/device_service.dart';
import '../../shared/widgets/common_widgets.dart';

class DeviceDetailScreen extends StatefulWidget {
  final int deviceId;
  const DeviceDetailScreen({super.key, required this.deviceId});

  @override
  State<DeviceDetailScreen> createState() => _DeviceDetailScreenState();
}

class _DeviceDetailScreenState extends State<DeviceDetailScreen> {
  DeviceDetailPayload? _detail;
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
      final res = await DeviceService(client).getDeviceDetail(widget.deviceId);
      if (mounted) setState(() => _detail = res);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text('Detail Perangkat #${widget.deviceId}')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? ErrorStateView(message: _error!, onRetry: _load)
              : RefreshIndicator(
                  onRefresh: _load,
                  child: ListView(
                    padding: const EdgeInsets.all(16),
                    children: [
                      Card(
                        child: Padding(
                          padding: const EdgeInsets.all(14),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                children: [
                                  Text(_detail!.device.deviceCode, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
                                  StatusPill(status: _detail!.device.connectionStatus),
                                ],
                              ),
                              const SizedBox(height: 6),
                              Text('Nama: ${_detail!.device.deviceName}'),
                              Text('Serial: ${_detail!.device.serialNumber}'),
                              Text('Firmware: ${_detail!.device.firmwareVersion ?? "—"}'),
                              Text('IP / MAC: ${_detail!.device.localIp ?? "—"} / ${_detail!.device.macAddress ?? "—"}'),
                              Text('Last Heartbeat: ${Formatters.dateTime(_detail!.device.lastHeartbeatAt)}'),
                            ],
                          ),
                        ),
                      ),
                      const SizedBox(height: 12),
                      Text('Riwayat Telemetry (${_detail!.telemetry.length})', style: const TextStyle(fontWeight: FontWeight.w700)),
                      const SizedBox(height: 6),
                      if (_detail!.telemetry.isEmpty)
                        const Card(child: Padding(padding: EdgeInsets.all(12), child: Text('Belum ada telemetry.')))
                      else
                        ..._detail!.telemetry.map((t) => Card(
                              child: ListTile(
                                dense: true,
                                title: Text('RSSI: ${t["rssi_dbm"] ?? "—"} dBm • Temp: ${t["temperature_c"] ?? "—"}°C'),
                                trailing: Text(Formatters.relativeTime(t['recorded_at'] as String?), style: const TextStyle(fontSize: 11)),
                              ),
                            )),
                      const SizedBox(height: 12),
                      Text('Riwayat Log & Error (${_detail!.logs.length})', style: const TextStyle(fontWeight: FontWeight.w700)),
                      const SizedBox(height: 6),
                      if (_detail!.logs.isEmpty)
                        const Card(child: Padding(padding: EdgeInsets.all(12), child: Text('Tidak ada log/error.')))
                      else
                        ..._detail!.logs.map((l) => Card(
                              child: ListTile(
                                dense: true,
                                title: Text((l['message'] ?? '').toString(), style: const TextStyle(fontSize: 12)),
                                subtitle: Text(Formatters.dateTime(l['logged_at'] as String?), style: const TextStyle(fontSize: 11)),
                                trailing: StatusPill(status: (l['log_level'] ?? 'info').toString()),
                              ),
                            )),
                      const SizedBox(height: 12),
                      Text('Riwayat Perintah (${_detail!.commands.length})', style: const TextStyle(fontWeight: FontWeight.w700)),
                      const SizedBox(height: 6),
                      if (_detail!.commands.isEmpty)
                        const Card(child: Padding(padding: EdgeInsets.all(12), child: Text('Belum ada perintah.')))
                      else
                        ..._detail!.commands.map((c) => Card(
                              child: ListTile(
                                dense: true,
                                title: Text('${c.commandType} ${c.reason != null ? "(${c.reason})" : ""}'),
                                subtitle: Text(Formatters.dateTime(c.issuedAt), style: const TextStyle(fontSize: 11)),
                                trailing: StatusPill(status: c.status),
                              ),
                            )),
                    ],
                  ),
                ),
    );
  }
}
