import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../core/network/api_client.dart';
import '../../core/security/permission_guard.dart';
import '../../core/utils/formatters.dart';
import '../../shared/models/models.dart';
import '../../shared/services/notification_service.dart';
import '../../shared/widgets/common_widgets.dart';
import '../auth/auth_provider.dart';

class NotificationsScreen extends StatefulWidget {
  const NotificationsScreen({super.key});

  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen> {
  static const _categories = [
    ('all', 'Semua'),
    ('parking', 'Parking'),
    ('payment', 'Payment'),
    ('reservation', 'Reservation'),
    ('iot', 'Device'),
    ('gate', 'Gate'),
    ('vehicle', 'ANPR'),
    ('security', 'Security'),
    ('system', 'System'),
    ('maintenance', 'Maintenance'),
  ];

  List<AppNotificationModel> _items = const [];
  String _selectedCat = 'all';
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
      final list = await NotificationService(context.read<ApiClient>()).listNotifications(
        category: _selectedCat == 'all' ? null : _selectedCat,
      );
      if (mounted) setState(() => _items = list);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _markAllRead() async {
    await NotificationService(context.read<ApiClient>()).markAllRead();
    await _load();
  }

  Future<void> _openDetail(AppNotificationModel n) async {
    if (!n.isRead) {
      await NotificationService(context.read<ApiClient>()).markAsRead(n.id);
      await _load();
    }
    if (!mounted) return;
    showModalBottomSheet<void>(
      context: context,
      builder: (_) => Padding(
        padding: const EdgeInsets.all(20),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                StatusPill(status: n.priority),
                Text(Formatters.dateTime(n.createdAt), style: const TextStyle(fontSize: 11, color: Colors.grey)),
              ],
            ),
            const SizedBox(height: 10),
            Text(n.title, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
            const SizedBox(height: 8),
            Text(n.message, style: const TextStyle(fontSize: 13)),
            const SizedBox(height: 14),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final svc = NotificationService(context.read<ApiClient>());
    final isTech = PermissionGuard.canAccessTechnicianMode(context.watch<AuthProvider>().user);

    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 10, 16, 6),
          child: Row(
            children: [
              Expanded(
                child: Text(
                  svc.pushAdapter.statusMessage,
                  style: const TextStyle(fontSize: 11, color: Colors.grey),
                ),
              ),
              TextButton.icon(
                onPressed: _markAllRead,
                icon: const Icon(Icons.done_all, size: 16),
                label: const Text('Tandai Semua'),
              ),
            ],
          ),
        ),
        SizedBox(
          height: 40,
          child: ListView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 14),
            children: _categories.map((cat) {
              final selected = _selectedCat == cat.$1;
              return Padding(
                padding: const EdgeInsets.only(right: 6),
                child: ChoiceChip(
                  label: Text(cat.$2, style: const TextStyle(fontSize: 11)),
                  selected: selected,
                  onSelected: (_) {
                    setState(() => _selectedCat = cat.$1);
                    _load();
                  },
                ),
              );
            }).toList(),
          ),
        ),
        if (isTech)
          const Padding(
            padding: EdgeInsets.symmetric(horizontal: 16, vertical: 4),
            child: Align(
              alignment: Alignment.centerLeft,
              child: Text(
                'Prioritas Teknisi: Device Offline, Gate Error, Kamera/ANPR Failed',
                style: TextStyle(fontSize: 11, color: Color(0xFFF59E0B), fontWeight: FontWeight.w600),
              ),
            ),
          ),
        Expanded(
          child: _loading && _items.isEmpty
              ? const Center(child: CircularProgressIndicator())
              : _error != null && _items.isEmpty
                  ? ErrorStateView(message: _error!, onRetry: _load)
                  : _items.isEmpty
                      ? const EmptyStateView(title: 'Tidak Ada Notifikasi', subtitle: 'Belum ada event notifikasi pada kategori ini.')
                      : RefreshIndicator(
                          onRefresh: _load,
                          child: ListView.builder(
                            padding: const EdgeInsets.all(14),
                            itemCount: _items.length,
                            itemBuilder: (context, idx) {
                              final n = _items[idx];
                              return Card(
                                child: ListTile(
                                  leading: Icon(
                                    n.isRead ? Icons.notifications_none : Icons.notifications_active,
                                    color: n.isRead ? Colors.grey : const Color(0xFF2563EB),
                                  ),
                                  title: Text(
                                    n.title,
                                    style: TextStyle(fontWeight: n.isRead ? FontWeight.w500 : FontWeight.w800, fontSize: 13),
                                  ),
                                  subtitle: Text('${n.message}\n${Formatters.relativeTime(n.createdAt)}', style: const TextStyle(fontSize: 11.5)),
                                  isThreeLine: true,
                                  trailing: StatusPill(status: n.priority),
                                  onTap: () => _openDetail(n),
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
