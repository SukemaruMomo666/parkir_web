import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:qr_flutter/qr_flutter.dart';

import '../../core/network/api_client.dart';
import '../../core/utils/formatters.dart';
import '../../shared/models/models.dart';
import '../../shared/services/payment_service.dart';
import '../../shared/widgets/common_widgets.dart';

class PaymentsScreen extends StatefulWidget {
  const PaymentsScreen({super.key});

  @override
  State<PaymentsScreen> createState() => _PaymentsScreenState();
}

class _PaymentsScreenState extends State<PaymentsScreen> {
  List<PaymentModel> _payments = const [];
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final list = await PaymentService(context.read<ApiClient>()).listPayments();
      if (mounted) setState(() => _payments = list);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  void _showPaymentDetail(PaymentModel p) {
    showDialog<void>(
      context: context,
      builder: (_) => AlertDialog(
        title: Text('Tagihan ${p.paymentReference}'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('Nominal: ${Formatters.currency(p.amount)}', style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15)),
            const SizedBox(height: 8),
            Row(children: [const Text('Status Server: '), StatusPill(status: p.status)]),
            const SizedBox(height: 8),
            Text('Gateway: ${p.gatewayProvider.toUpperCase()}'),
            Text('Terverifikasi Webhook: ${p.verifiedByWebhook ? "Ya" : "Menunggu Gateway"}'),
            if (p.qrString != null && p.qrString!.isNotEmpty) ...[
              const SizedBox(height: 12),
              Center(
                child: Container(
                  padding: const EdgeInsets.all(10),
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(16),
                    border: Border.all(color: const Color(0xFFE2E8F0)),
                  ),
                  child: SizedBox(
                    width: 170,
                    height: 170,
                    child: QrImageView(data: p.qrString!, version: QrVersions.auto),
                  ),
                ),
              ),
            ],
            const SizedBox(height: 10),
            const Text(
              'Keamanan: Status lunas hanya diperbarui otomatis setelah backend memverifikasi webhook payment gateway.',
              style: TextStyle(fontSize: 11, color: Colors.grey),
            ),
          ],
        ),
        actions: [TextButton(onPressed: () => Navigator.pop(context), child: const Text('Tutup'))],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    if (_loading && _payments.isEmpty) {
      return const Center(child: NusaPark3DLoader(label: 'Memuat transaksi & tagihan...'));
    }
    if (_error != null && _payments.isEmpty) return ErrorStateView(message: _error!, onRetry: _load);
    if (_payments.isEmpty) {
      return EmptyStateView(
        title: 'Belum Ada Tagihan atau Transaksi',
        subtitle: 'Data pembayaran parkir dan reservasi Anda akan muncul otomatis di sini.',
        icon: Icons.receipt_long_outlined,
        actionLabel: 'Muat Ulang',
        actionIcon: Icons.refresh,
        onAction: _load,
      );
    }

    final isDark = Theme.of(context).brightness == Brightness.dark;
    final muted = isDark ? const Color(0xFF94A3B8) : const Color(0xFF475569);

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView.builder(
        padding: const EdgeInsets.all(16),
        itemCount: _payments.length,
        itemBuilder: (context, idx) {
          final p = _payments[idx];
          return StaggeredFadeSlide(
            index: idx,
            child: InteractiveGlassCard(
              onTap: () => _showPaymentDetail(p),
              child: Row(
                children: [
                  Container(
                    width: 42,
                    height: 42,
                    decoration: BoxDecoration(
                      color: Theme.of(context).colorScheme.primary.withValues(alpha: 0.12),
                      borderRadius: BorderRadius.circular(12),
                    ),
                    alignment: Alignment.center,
                    child: Icon(Icons.payments_outlined, color: Theme.of(context).colorScheme.primary),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          '${p.paymentReference} • ${Formatters.currency(p.amount)}',
                          style: const TextStyle(fontWeight: FontWeight.w800),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          'Gateway: ${p.gatewayProvider} • Dibayar: ${Formatters.dateTime(p.paidAt)}',
                          style: TextStyle(fontSize: 12, color: muted),
                        ),
                      ],
                    ),
                  ),
                  StatusPill(status: p.status),
                ],
              ),
            ),
          );
        },
      ),
    );
  }
}
