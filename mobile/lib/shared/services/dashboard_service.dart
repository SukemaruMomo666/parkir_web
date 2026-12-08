import '../../core/network/api_client.dart';
import '../models/models.dart';

class OverviewData {
  final OverviewKpis kpis;
  final List<RecentActivityItem> recentActivities;

  const OverviewData({
    required this.kpis,
    required this.recentActivities,
  });
}

class DashboardService {
  final ApiClient client;
  const DashboardService(this.client);

  Future<OverviewData> fetchAdminOverview() async {
    final res = await client.get('/control-center/overview');
    final data = res['data'] as Map<String, dynamic>;
    return OverviewData(
      kpis: OverviewKpis.fromJson(data['kpis'] as Map<String, dynamic>),
      recentActivities: (data['recent_activities'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(RecentActivityItem.fromJson)
          .toList(),
    );
  }
}
