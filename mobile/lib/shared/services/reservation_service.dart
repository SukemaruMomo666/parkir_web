import '../../core/network/api_client.dart';
import '../models/models.dart';

class ReservationService {
  final ApiClient client;
  const ReservationService(this.client);

  Future<List<ParkingLocationModel>> searchLocations({
    String? q,
    bool availableOnly = false,
  }) async {
    final res = await client.get(
      '/parking/locations',
      query: {
        'q': q,
        if (availableOnly) 'available_only': 1,
        'per_page': 30,
      },
    );
    final rows = res['data'] as List<dynamic>? ?? const [];
    return rows
        .whereType<Map<String, dynamic>>()
        .map(ParkingLocationModel.fromJson)
        .toList();
  }

  Future<Map<String, dynamic>> getLocationAvailability(int locationId) async {
    final res = await client.get('/parking/locations/$locationId/availability');
    return (res['data'] as Map<String, dynamic>?) ?? const {};
  }

  Future<List<ReservationModel>> listReservations({String? status}) async {
    final res = await client.get(
      '/reservations',
      query: {'status': status, 'per_page': 30},
    );
    final rows = res['data'] as List<dynamic>? ?? const [];
    return rows
        .whereType<Map<String, dynamic>>()
        .map(ReservationModel.fromJson)
        .toList();
  }

  Future<ReservationModel> createReservation({
    required int locationId,
    required int vehicleId,
    required String scheduledDate,
    required String arrivalTime,
    required int durationHours,
    int? parkingAreaId,
    int? parkingSlotId,
  }) async {
    final res = await client.post(
      '/reservations',
      body: {
        'location_id': locationId,
        'vehicle_id': vehicleId,
        'scheduled_date': scheduledDate,
        'arrival_time': arrivalTime,
        'duration_hours': durationHours,
        'parking_area_id': ?parkingAreaId,
        'parking_slot_id': ?parkingSlotId,
      },
    );
    final data = res['data'] as Map<String, dynamic>;
    return ReservationModel.fromJson(data['reservation'] as Map<String, dynamic>);
  }

  Future<void> cancelReservation(int id, String reason) async {
    await client.post(
      '/reservations/$id/cancel',
      body: {'cancellation_reason': reason.trim()},
    );
  }
}
