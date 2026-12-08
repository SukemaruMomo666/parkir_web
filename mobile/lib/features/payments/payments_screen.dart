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
            Text('Nominal: ${Formatters.currency(p.amount)}', style: const TextStyle(fontWeight: FontWeight.w700)),
            const SizedBox(height: 6),
            Row(children: [const Text('Status Server: '), StatusPill(status: p.status)]),
            const SizedBox(height: 6),
            Text('Gateway: ${p.gatewayProvider.toUpperCase()}'),
            Text('Terverifikasi Webhook: ${p.verifiedByWebhook ? "Ya" : "Menunggu Gateway"}'),
            if (p.qrString != null && p.qrString!.isNotEmpty) ...[
              const SizedBox(height: 12),
              Center(
                child: SizedBox(
                  width: 170,
                  height: 170,
                  child: QrImageView(data: p.qrString!, version: QrVersions.auto),
                ),
              ),
            ],
            const SizedBox(height: 8),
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
    if (_loading && _payments.isEmpty) return const Center(child: CircularProgressIndicator());
    if (_error != null && _payments.isEmpty) return ErrorStateView(message: _error!, onRetry: _load);
    if (_payments.isEmpty) {
      return const EmptyStateView(
        title: 'Belum Ada Tagihan atau Transaksi',
        subtitle: 'Data pembayaran parkir dan reservasi Anda akan muncul di sini.',
      );
    }

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView.builder(
        padding: const EdgeInsets.all(16),
        itemCount: _payments.length,
        itemBuilder: (context, idx) {
          final p = _payments[idx];
          return Card(
            child: ListTile(
              title: Text('${p.paymentReference} • ${Formatters.currency(p.amount)}', style: const TextStyle(fontWeight: FontWeight.w800)),
              subtitle: Text('Gateway: ${p.gatewayProvider} • Dibayar: ${Formatters.dateTime(p.paidAt)}', style: const TextStyle(fontSize: 12)),
              trailing: StatusPill(status: p.status),
              onTap: () => _showPaymentDetail(p),
            ),
          );
        },
      ),
    );
  }
}
