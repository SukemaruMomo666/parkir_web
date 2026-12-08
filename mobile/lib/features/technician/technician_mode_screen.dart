import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../core/network/api_client.dart';
import '../../core/utils/formatters.dart';
import '../../shared/models/models.dart';
import '../../shared/services/device_service.dart';
import '../../shared/services/technician_service.dart';
import '../../shared/widgets/common_widgets.dart';

class TechnicianModeScreen extends StatefulWidget {
  const TechnicianModeScreen({super.key});

  @override
  State<TechnicianModeScreen> createState() => _TechnicianModeScreenState();
}

class _TechnicianModeScreenState extends State<TechnicianModeScreen> {
  List<IoTDeviceModel> _devices = const [];
  int? _selectedId;
  RemoteSupportPayload? _diagnostics;
  final _noteCtrl = TextEditingController();
  String _resolutionStatus = 'investigating';
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _loadDevices();
  }

  @override
  void dispose() {
    _noteCtrl.dispose();
    super.dispose();
  }

  Future<void> _loadDevices() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final list = await DeviceService(context.read<ApiClient>()).listDevices();
      if (mounted) {
        setState(() {
          _devices = list;
          if (list.isNotEmpty) _selectedId ??= list.first.id;
        });
      }
      if (_selectedId != null) await _loadDiagnostics(_selectedId!);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _loadDiagnostics(int deviceId) async {
    try {
      final diag = await TechnicianService(context.read<ApiClient>()).getDeviceDiagnostics(deviceId);
      if (mounted) setState(() => _diagnostics = diag);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    }
  }

  Future<void> _submitNote() async {
    if (_selectedId == null || _noteCtrl.text.trim().length < 4) return;
    try {
      await TechnicianService(context.read<ApiClient>()).addInspectionNote(
        deviceId: _selectedId!,
        note: _noteCtrl.text,
        resolutionStatus: _resolutionStatus,
      );
      _noteCtrl.clear();
      await _loadDiagnostics(_selectedId!);
    } on ApiException catch (e) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading && _devices.isEmpty) return const Center(child: CircularProgressIndicator());
    if (_error != null && _devices.isEmpty) return ErrorStateView(message: _error!, onRetry: _loadDevices);
    if (_devices.isEmpty) {
      return const EmptyStateView(title: 'Tidak Ada Perangkat IoT', subtitle: 'Daftar perangkat bermasalah & diagnosa akan muncul di sini.');
    }

    return RefreshIndicator(
      onRefresh: _loadDevices,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          DropdownButtonFormField<int>(
            initialValue: _selectedId,
            decoration: const InputDecoration(labelText: 'Pilih Perangkat Diagnosa', border: OutlineInputBorder()),
            items: _devices
                .map((d) => DropdownMenuItem(value: d.id, child: Text('${d.deviceCode} (${d.connectionStatus})')))
                .toList(),
            onChanged: (v) {
              if (v != null) {
                setState(() => _selectedId = v);
                _loadDiagnostics(v);
              }
            },
          ),
          if (_diagnostics != null) ...[
            const SizedBox(height: 12),
            Card(
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Text(_diagnostics!.device.deviceName, style: const TextStyle(fontWeight: FontWeight.w800)),
                        StatusPill(status: _diagnostics!.device.connectionStatus),
                      ],
                    ),
                    const SizedBox(height: 6),
                    Text('FW: ${_diagnostics!.device.firmwareVersion ?? "—"} • IP: ${_diagnostics!.device.localIp ?? "—"}', style: const TextStyle(fontSize: 12)),
                    const SizedBox(height: 10),
                    DropdownButtonFormField<String>(
                      initialValue: _resolutionStatus,
                      decoration: const InputDecoration(labelText: 'Status Penanganan', border: OutlineInputBorder()),
                      items: const [
                        DropdownMenuItem(value: 'open', child: Text('Open')),
                        DropdownMenuItem(value: 'investigating', child: Text('Investigating')),
                        DropdownMenuItem(value: 'resolved', child: Text('Resolved')),
                      ],
                      onChanged: (v) {
                        if (v != null) setState(() => _resolutionStatus = v);
                      },
                    ),
                    const SizedBox(height: 10),
                    TextField(
                      controller: _noteCtrl,
                      maxLines: 2,
                      decoration: const InputDecoration(labelText: 'Catatan Pemeriksaan Teknisi', border: OutlineInputBorder()),
                    ),
                    const SizedBox(height: 10),
                    FilledButton(onPressed: _submitNote, child: const Text('Simpan Catatan Audit')),
                  ],
                ),
              ),
            ),
            const SizedBox(height: 12),
            Text('Riwayat Error (${_diagnostics!.errorHistory.length}) • Catatan (${_diagnostics!.technicianNotes.length})', style: const TextStyle(fontWeight: FontWeight.w700)),
            const SizedBox(height: 6),
            ..._diagnostics!.technicianNotes.map((n) => Card(
                  child: ListTile(
                    title: Text((n['note'] ?? '').toString(), style: const TextStyle(fontSize: 12)),
                    subtitle: Text('${n["author_name"]} • ${Formatters.dateTime(n["logged_at"] as String?)}', style: const TextStyle(fontSize: 11)),
                    trailing: StatusPill(status: (n['resolution_status'] ?? 'open').toString()),
                  ),
                )),
          ],
        ],
      ),
    );
  }
}
