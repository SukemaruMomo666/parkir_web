import '../../core/network/api_client.dart';
import '../models/models.dart';

abstract class PushNotificationAdapter {
  bool get isConfigured;
  String get statusMessage;
}

/// Safe placeholder until Firebase google-services.json and FCM server key are provisioned.
class UnconfiguredFcmAdapter implements PushNotificationAdapter {
  const UnconfiguredFcmAdapter();

  @override
  bool get isConfigured => false;

  @override
  String get statusMessage =>
      'FCM belum dikonfigurasi (menggunakan HTTP Polling 15 detik sebagai jalur resmi).';
}

class NotificationService {
  final ApiClient client;
  final PushNotificationAdapter pushAdapter;

  const NotificationService(
    this.client, {
    this.pushAdapter = const UnconfiguredFcmAdapter(),
  });

  Future<List<AppNotificationModel>> listNotifications({String? category}) async {
    final res = await client.get(
      '/notifications',
      query: {'category': category, 'per_page': 40},
    );
    final rows = res['data'] as List<dynamic>? ?? const [];
    return rows
        .whereType<Map<String, dynamic>>()
        .map(AppNotificationModel.fromJson)
        .toList();
  }

  Future<int> fetchUnreadCount() async {
    final res = await client.get('/notifications/unread-count');
    final data = res['data'] as Map<String, dynamic>;
    return (data['unread_count'] as num?)?.toInt() ?? 0;
  }

  Future<void> markAsRead(int id) async {
    await client.patch('/notifications/$id/read');
  }

  Future<void> markAllRead() async {
    await client.post('/notifications/read-all', body: const {});
  }
}
