import '../../core/network/api_client.dart';
import '../models/models.dart';

class PaymentService {
  final ApiClient client;
  const PaymentService(this.client);

  Future<List<PaymentModel>> listPayments({String? status}) async {
    final res = await client.get(
      '/payments',
      query: {'status': status, 'per_page': 30},
    );
    final rows = res['data'] as List<dynamic>? ?? const [];
    return rows
        .whereType<Map<String, dynamic>>()
        .map(PaymentModel.fromJson)
        .toList();
  }

  Future<PaymentModel> initiatePayment({
    int? parkingSessionId,
    int? reservationId,
    String paymentMethodCode = 'qris',
    required String idempotencyKey,
  }) async {
    final res = await client.post(
      '/payments',
      body: {
        'parking_session_id': ?parkingSessionId,
        'reservation_id': ?reservationId,
        'payment_method_code': paymentMethodCode,
        'idempotency_key': idempotencyKey,
      },
    );
    final data = res['data'] as Map<String, dynamic>;
    return PaymentModel.fromJson(data['payment'] as Map<String, dynamic>);
  }
}
