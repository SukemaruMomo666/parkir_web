import '../../core/network/api_client.dart';
import '../models/models.dart';

class DeviceService {
  final ApiClient client;
  const DeviceService(this.client);

  Future<List<IoTDeviceModel>> listDevices({
    String? connectionStatus,
    String? operationalStatus,
    String? q,
  }) async {
    final res = await client.get(
      '/iot/devices',
      query: {
        'connection_status': connectionStatus,
        'operational_status': operationalStatus,
        'q': q,
        'per_page': 50,
      },
    );
    final rows = res['data'] as List<dynamic>? ?? const [];
    return rows
        .whereType<Map<String, dynamic>>()
        .map(IoTDeviceModel.fromJson)
        .toList();
  }

  Future<DeviceDetailPayload> getDeviceDetail(int deviceId) async {
    final detailRes = await client.get('/iot/devices/$deviceId');
    final cmdRes = await client.get('/control-center/devices/$deviceId/commands');

    final d = detailRes['data'] as Map<String, dynamic>;
    final commands = (cmdRes['data'] as List<dynamic>? ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(GateCommandModel.fromJson)
        .toList();

    return DeviceDetailPayload(
      device: IoTDeviceModel.fromJson(d['device'] as Map<String, dynamic>),
      telemetry: (d['latest_telemetry'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .toList(),
      logs: (d['recent_logs'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .toList(),
      commands: commands,
    );
  }
}
