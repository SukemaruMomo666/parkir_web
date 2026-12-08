import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../core/network/api_client.dart';
import '../../core/security/permission_guard.dart';
import '../../core/utils/formatters.dart';
import '../../shared/models/models.dart';
import '../../shared/services/anpr_service.dart';
import '../../shared/widgets/common_widgets.dart';
import '../auth/auth_provider.dart';

class AnprMonitoringScreen extends StatefulWidget {
  const AnprMonitoringScreen({super.key});

  @override
  State<AnprMonitoringScreen> createState() => _AnprMonitoringScreenState();
}

class _AnprMonitoringScreenState extends State<AnprMonitoringScreen> {
  List<AnprRecognitionModel> _items = const [];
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
      final list = await AnprService(client).listRecognitions();
      if (mounted) setState(() => _items = list);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _openReviewDialog(AnprRecognitionModel item) async {
    final plateCtrl = TextEditingController(text: item.normalizedPlate ?? item.rawPlate ?? '');
    final notesCtrl = TextEditingController();
    String action = 'approve';

    final saved = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setModalState) => AlertDialog(
          title: Text('Verifikasi ANPR #${item.id}'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              DropdownButtonFormField<String>(
                initialValue: action,
                decoration: const InputDecoration(labelText: 'Keputusan', border: OutlineInputBorder()),
                items: const [
                  DropdownMenuItem(value: 'approve', child: Text('Setujui Hasil')),
                  DropdownMenuItem(value: 'correct', child: Text('Koreksi Plat Nomor')),
                ],
                onChanged: (v) {
                  if (v != null) setModalState(() => action = v);
                },
              ),
              if (action == 'correct') ...[
                const SizedBox(height: 10),
                TextField(
                  controller: plateCtrl,
                  decoration: const InputDecoration(labelText: 'Plat Nomor Benar', border: OutlineInputBorder()),
                ),
              ],
              const SizedBox(height: 10),
              TextField(
                controller: notesCtrl,
                decoration: const InputDecoration(labelText: 'Catatan Verifikasi (Wajib)', border: OutlineInputBorder()),
              ),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: const Text('Batal')),
            FilledButton(
              onPressed: () {
                if (notesCtrl.text.trim().length < 4) return;
                Navigator.of(ctx).pop(true);
              },
              child: const Text('Simpan'),
            ),
          ],
        ),
      ),
    );

    if (saved != true || !mounted) return;
    try {
      await AnprService(context.read<ApiClient>()).reviewRecognition(
        id: item.id,
        action: action,
        correctedPlate: action == 'correct' ? plateCtrl.text : null,
        reviewNotes: notesCtrl.text,
      );
      await _load();
    } on ApiException catch (e) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
    }
  }

  @override
  Widget build(BuildContext context) {
    final canReview = PermissionGuard.canReviewAnpr(context.watch<AuthProvider>().user);

    if (_loading && _items.isEmpty) return const Center(child: CircularProgressIndicator());
    if (_error != null && _items.isEmpty) return ErrorStateView(message: _error!, onRetry: _load);
    if (_items.isEmpty) {
      return const EmptyStateView(
        title: 'Belum Ada Capture ANPR',
        subtitle: 'Menunggu hasil pengenalan kamera ESP32-S3 OV5640 melalui API Laravel.',
      );
    }

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView.builder(
        padding: const EdgeInsets.all(16),
        itemCount: _items.length,
        itemBuilder: (context, idx) {
          final item = _items[idx];
          return Card(
            child: ListTile(
              title: Text(
                item.normalizedPlate ?? item.rawPlate ?? 'TIDAK TERBACA',
                style: const TextStyle(fontWeight: FontWeight.w800),
              ),
              subtitle: Text(
                '${item.locationName ?? "—"} (${item.gateName ?? "—"})\nConfidence: ${item.confidenceScore?.toStringAsFixed(1) ?? "—"}% • ${Formatters.dateTime(item.createdAt)}',
                style: const TextStyle(fontSize: 12),
              ),
              isThreeLine: true,
              trailing: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  StatusPill(status: item.reviewStatus),
                  if (canReview)
                    InkWell(
                      onTap: () => _openReviewDialog(item),
                      child: const Padding(
                        padding: EdgeInsets.only(top: 4),
                        child: Text('Periksa', style: TextStyle(fontSize: 11, color: Color(0xFF2563EB), fontWeight: FontWeight.bold)),
                      ),
                    ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }
}
