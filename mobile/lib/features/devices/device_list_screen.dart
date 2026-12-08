import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../core/network/api_client.dart';
import '../../core/utils/formatters.dart';
import '../../shared/models/models.dart';
import '../../shared/services/device_service.dart';
import '../../shared/widgets/common_widgets.dart';
import 'device_detail_screen.dart';

class DeviceListScreen extends StatefulWidget {
  const DeviceListScreen({super.key});

  @override
  State<DeviceListScreen> createState() => _DeviceListScreenState();
}

class _DeviceListScreenState extends State<DeviceListScreen> {
  List<IoTDeviceModel> _devices = const [];
  String _statusFilter = 'all';
  String _search = '';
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
      final list = await DeviceService(client).listDevices(
        connectionStatus: (_statusFilter == 'online' || _statusFilter == 'offline') ? _statusFilter : null,
        operationalStatus: _statusFilter == 'maintenance' ? 'maintenance' : null,
        q: _search.trim().isEmpty ? null : _search.trim(),
      );
      if (mounted) setState(() => _devices = list);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
          child: Row(
            children: [
              Expanded(
                child: TextField(
                  decoration: const InputDecoration(
                    hintText: 'Cari kode/nama/IP perangkat...',
                    isDense: true,
                    prefixIcon: Icon(Icons.search, size: 18),
                    border: OutlineInputBorder(),
                  ),
                  onChanged: (v) {
                    _search = v;
                    _load();
                  },
                ),
              ),
              const SizedBox(width: 8),
              DropdownButton<String>(
                value: _statusFilter,
                onChanged: (v) {
                  if (v != null) {
                    setState(() => _statusFilter = v);
                    _load();
                  }
                },
                items: const [
                  DropdownMenuItem(value: 'all', child: Text('Semua')),
                  DropdownMenuItem(value: 'online', child: Text('Online')),
                  DropdownMenuItem(value: 'offline', child: Text('Offline')),
                  DropdownMenuItem(value: 'maintenance', child: Text('Maintenance')),
                ],
              ),
            ],
          ),
        ),
        Expanded(
          child: _loading && _devices.isEmpty
              ? const Center(child: CircularProgressIndicator())
              : _error != null && _devices.isEmpty
                  ? ErrorStateView(message: _error!, onRetry: _load)
                  : _devices.isEmpty
                      ? const EmptyStateView(
                          title: 'Belum Ada Perangkat IoT',
                          subtitle: 'Tidak ada perangkat ditemukan untuk filter yang dipilih.',
                        )
                      : RefreshIndicator(
                          onRefresh: _load,
                          child: ListView.builder(
                            padding: const EdgeInsets.all(16),
                            itemCount: _devices.length,
                            itemBuilder: (context, idx) {
                              final d = _devices[idx];
                              return Card(
                                child: ListTile(
                                  title: Text('${d.deviceCode} • ${d.deviceName}', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
                                  subtitle: Text(
                                    '${d.deviceType} • ${d.locationName ?? "—"} (${d.gateName ?? "—"})\nFW: ${d.firmwareVersion ?? "—"} • Heartbeat: ${Formatters.relativeTime(d.lastHeartbeatAt)}${d.lastErrorMessage != null ? "\nError: ${d.lastErrorMessage}" : ""}',
                                    style: const TextStyle(fontSize: 11.5),
                                  ),
                                  isThreeLine: true,
                                  trailing: StatusPill(status: d.connectionStatus),
                                  onTap: () {
                                    Navigator.of(context).push(
                                      MaterialPageRoute(
                                        builder: (_) => DeviceDetailScreen(deviceId: d.id),
                                      ),
                                    );
                                  },
                                ),
                              );
                            },
                          ),
                        ),
        ),
      ],
    );
  }
}
