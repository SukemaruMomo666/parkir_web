class AuthUser {
  final int id;
  final String name;
  final String email;
  final String? status;
  final String role;
  final List<String> roles;
  final List<String> permissions;
  final int? activeVendorId;

  const AuthUser({
    required this.id,
    required this.name,
    required this.email,
    this.status,
    required this.role,
    required this.roles,
    required this.permissions,
    this.activeVendorId,
  });

  factory AuthUser.fromJson(Map<String, dynamic> json) {
    return AuthUser(
      id: (json['id'] as num).toInt(),
      name: (json['name'] as String?) ?? '',
      email: (json['email'] as String?) ?? '',
      status: json['status'] as String?,
      role: (json['role'] as String?) ?? 'Driver',
      roles: (json['roles'] as List<dynamic>? ?? const [])
          .map((e) => e.toString())
          .toList(),
      permissions: (json['permissions'] as List<dynamic>? ?? const [])
          .map((e) => e.toString())
          .toList(),
      activeVendorId: (json['active_vendor_id'] as num?)?.toInt(),
    );
  }
}

class OverviewKpis {
  final int totalLocations;
  final int totalGates;
  final int totalDevices;
  final int devicesOnline;
  final int devicesOffline;
  final int devicesMaintenance;
  final int gatesActive;
  final int gatesFaulty;
  final int activeVehiclesParked;
  final int transactionsToday;
  final int revenueToday;
  final int systemErrors24h;

  const OverviewKpis({
    required this.totalLocations,
    required this.totalGates,
    required this.totalDevices,
    required this.devicesOnline,
    required this.devicesOffline,
    required this.devicesMaintenance,
    required this.gatesActive,
    required this.gatesFaulty,
    required this.activeVehiclesParked,
    required this.transactionsToday,
    required this.revenueToday,
    required this.systemErrors24h,
  });

  factory OverviewKpis.fromJson(Map<String, dynamic> json) {
    return OverviewKpis(
      totalLocations: (json['total_locations'] as num?)?.toInt() ?? 0,
      totalGates: (json['total_gates'] as num?)?.toInt() ?? 0,
      totalDevices: (json['total_devices'] as num?)?.toInt() ?? 0,
      devicesOnline: (json['devices_online'] as num?)?.toInt() ?? 0,
      devicesOffline: (json['devices_offline'] as num?)?.toInt() ?? 0,
      devicesMaintenance: (json['devices_maintenance'] as num?)?.toInt() ?? 0,
      gatesActive: (json['gates_active'] as num?)?.toInt() ?? 0,
      gatesFaulty: (json['gates_faulty'] as num?)?.toInt() ?? 0,
      activeVehiclesParked: (json['active_vehicles_parked'] as num?)?.toInt() ?? 0,
      transactionsToday: (json['transactions_today'] as num?)?.toInt() ?? 0,
      revenueToday: (json['revenue_today'] as num?)?.toInt() ?? 0,
      systemErrors24h: (json['system_errors_24h'] as num?)?.toInt() ?? 0,
    );
  }
}

class RecentActivityItem {
  final String id;
  final String type;
  final String category;
  final String severity;
  final String source;
  final String? locationName;
  final String summary;
  final String? occurredAt;

  const RecentActivityItem({
    required this.id,
    required this.type,
    required this.category,
    required this.severity,
    required this.source,
    this.locationName,
    required this.summary,
    this.occurredAt,
  });

  factory RecentActivityItem.fromJson(Map<String, dynamic> json) {
    return RecentActivityItem(
      id: (json['id'] ?? '').toString(),
      type: (json['type'] ?? '').toString(),
      category: (json['category'] ?? 'system').toString(),
      severity: (json['severity'] ?? 'info').toString(),
      source: (json['source'] ?? '').toString(),
      locationName: json['location_name'] as String?,
      summary: (json['summary'] ?? '').toString(),
      occurredAt: json['occurred_at'] as String?,
    );
  }
}

class IoTDeviceModel {
  final int id;
  final String deviceCode;
  final String deviceName;
  final String deviceType;
  final String serialNumber;
  final String connectionStatus;
  final String operationalStatus;
  final String? firmwareVersion;
  final String? lastHeartbeatAt;
  final String? lastErrorMessage;
  final String? localIp;
  final String? macAddress;
  final String? locationName;
  final String? gateName;

  const IoTDeviceModel({
    required this.id,
    required this.deviceCode,
    required this.deviceName,
    required this.deviceType,
    required this.serialNumber,
    required this.connectionStatus,
    required this.operationalStatus,
    this.firmwareVersion,
    this.lastHeartbeatAt,
    this.lastErrorMessage,
    this.localIp,
    this.macAddress,
    this.locationName,
    this.gateName,
  });

  factory IoTDeviceModel.fromJson(Map<String, dynamic> json) {
    final loc = json['location'] as Map<String, dynamic>?;
    final gate = json['gate'] as Map<String, dynamic>?;
    return IoTDeviceModel(
      id: (json['id'] as num).toInt(),
      deviceCode: (json['device_code'] ?? '').toString(),
      deviceName: (json['device_name'] ?? '').toString(),
      deviceType: (json['device_type'] ?? '').toString(),
      serialNumber: (json['serial_number'] ?? '').toString(),
      connectionStatus: (json['connection_status'] ?? 'offline').toString(),
      operationalStatus: (json['operational_status'] ?? 'active').toString(),
      firmwareVersion: json['firmware_version'] as String?,
      lastHeartbeatAt: json['last_heartbeat_at'] as String?,
      lastErrorMessage: json['last_error_message'] as String?,
      localIp: json['local_ip'] as String?,
      macAddress: json['mac_address'] as String?,
      locationName: (loc?['name'] ?? json['location_name']) as String?,
      gateName: (gate?['name'] ?? json['gate_name']) as String?,
    );
  }
}

class GateCommandModel {
  final int id;
  final String commandType;
  final String status;
  final String? reason;
  final String? errorMessage;
  final String? issuedAt;
  final String? executedAt;

  const GateCommandModel({
    required this.id,
    required this.commandType,
    required this.status,
    this.reason,
    this.errorMessage,
    this.issuedAt,
    this.executedAt,
  });

  factory GateCommandModel.fromJson(Map<String, dynamic> json) {
    return GateCommandModel(
      id: (json['id'] as num).toInt(),
      commandType: (json['command_type'] ?? '').toString(),
      status: (json['status'] ?? 'pending').toString(),
      reason: json['reason'] as String?,
      errorMessage: json['error_message'] as String?,
      issuedAt: json['issued_at'] as String?,
      executedAt: json['executed_at'] as String?,
    );
  }
}

class GateControlModel {
  final int id;
  final String gateCode;
  final String gateName;
  final String direction;
  final String operationalStatus;
  final String? locationName;
  final String esp32Status;
  final String servoStatus;
  final String cameraStatus;
  final String sensorStatus;
  final GateCommandModel? latestCommand;
  final List<Map<String, dynamic>> recentSessions;

  const GateControlModel({
    required this.id,
    required this.gateCode,
    required this.gateName,
    required this.direction,
    required this.operationalStatus,
    this.locationName,
    required this.esp32Status,
    required this.servoStatus,
    required this.cameraStatus,
    required this.sensorStatus,
    this.latestCommand,
    this.recentSessions = const [],
  });

  factory GateControlModel.fromJson(Map<String, dynamic> json) {
    final comp = (json['components'] as Map<String, dynamic>?) ?? const {};
    final cmdJson = json['latest_command'] as Map<String, dynamic>?;
    return GateControlModel(
      id: (json['id'] as num).toInt(),
      gateCode: (json['gate_code'] ?? '').toString(),
      gateName: (json['gate_name'] ?? '').toString(),
      direction: (json['direction'] ?? 'entry').toString(),
      operationalStatus: (json['operational_status'] ?? 'unknown').toString(),
      locationName: json['location_name'] as String?,
      esp32Status: (comp['esp32_status'] ?? 'unknown').toString(),
      servoStatus: (comp['servo_status'] ?? 'unknown').toString(),
      cameraStatus: (comp['camera_status'] ?? 'unknown').toString(),
      sensorStatus: (comp['sensor_status'] ?? 'unknown').toString(),
      latestCommand: cmdJson != null ? GateCommandModel.fromJson(cmdJson) : null,
      recentSessions: (json['recent_sessions'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .toList(),
    );
  }
}

class AnprRecognitionModel {
  final int id;
  final String? rawPlate;
  final String? normalizedPlate;
  final double? confidenceScore;
  final String processingStatus;
  final String reviewStatus;
  final String? imageUrl;
  final String? locationName;
  final String? gateName;
  final String? createdAt;

  const AnprRecognitionModel({
    required this.id,
    this.rawPlate,
    this.normalizedPlate,
    this.confidenceScore,
    required this.processingStatus,
    required this.reviewStatus,
    this.imageUrl,
    this.locationName,
    this.gateName,
    this.createdAt,
  });

  factory AnprRecognitionModel.fromJson(Map<String, dynamic> json) {
    final loc = json['location'] as Map<String, dynamic>?;
    final gate = json['gate'] as Map<String, dynamic>?;
    return AnprRecognitionModel(
      id: (json['id'] as num).toInt(),
      rawPlate: json['raw_plate'] as String?,
      normalizedPlate: json['normalized_plate'] as String?,
      confidenceScore: (json['confidence_score'] as num?)?.toDouble(),
      processingStatus: (json['processing_status'] ?? '').toString(),
      reviewStatus: (json['review_status'] ?? 'pending').toString(),
      imageUrl: json['image_url'] as String?,
      locationName: loc?['name'] as String?,
      gateName: gate?['name'] as String?,
      createdAt: json['created_at'] as String?,
    );
  }
}

class VehicleModel {
  final int id;
  final String plateNumber;
  final String vehicleType;
  final String? brand;
  final String? model;
  final String? color;
  final bool isDefault;

  const VehicleModel({
    required this.id,
    required this.plateNumber,
    required this.vehicleType,
    this.brand,
    this.model,
    this.color,
    required this.isDefault,
  });

  factory VehicleModel.fromJson(Map<String, dynamic> json) {
    return VehicleModel(
      id: (json['id'] as num).toInt(),
      plateNumber: (json['plate_number'] ?? '').toString(),
      vehicleType: (json['vehicle_type'] ?? 'car').toString(),
      brand: json['brand'] as String?,
      model: json['model'] as String?,
      color: json['color'] as String?,
      isDefault: json['is_default'] == true,
    );
  }
}

class ParkingSessionModel {
  final int id;
  final String sessionCode;
  final String plateNumber;
  final String vehicleType;
  final String status;
  final String paymentStatus;
  final int totalFee;
  final String? locationName;
  final String? enteredAt;
  final String? exitedAt;
  final String? ticketQrPayload;

  const ParkingSessionModel({
    required this.id,
    required this.sessionCode,
    required this.plateNumber,
    required this.vehicleType,
    required this.status,
    required this.paymentStatus,
    required this.totalFee,
    this.locationName,
    this.enteredAt,
    this.exitedAt,
    this.ticketQrPayload,
  });

  factory ParkingSessionModel.fromJson(Map<String, dynamic> json) {
    final loc = json['location'] as Map<String, dynamic>?;
    final ticket = json['ticket'] as Map<String, dynamic>?;
    return ParkingSessionModel(
      id: (json['id'] as num).toInt(),
      sessionCode: (json['session_code'] ?? '').toString(),
      plateNumber: (json['plate_number'] ?? '').toString(),
      vehicleType: (json['vehicle_type'] ?? 'car').toString(),
      status: (json['status'] ?? '').toString(),
      paymentStatus: (json['payment_status'] ?? 'unpaid').toString(),
      totalFee: (json['total_fee'] as num?)?.toInt() ?? 0,
      locationName: (loc?['name'] ?? json['location_name']) as String?,
      enteredAt: json['entered_at'] as String?,
      exitedAt: json['exited_at'] as String?,
      ticketQrPayload: ticket?['qr_payload'] as String?,
    );
  }
}

class ParkingLocationModel {
  final int id;
  final String code;
  final String name;
  final String address;
  final String city;
  final double? latitude;
  final double? longitude;
  final int totalCapacity;
  final int availableSlots;
  final int? baseFee;
  final bool supportsReservation;

  const ParkingLocationModel({
    required this.id,
    required this.code,
    required this.name,
    required this.address,
    required this.city,
    this.latitude,
    this.longitude,
    required this.totalCapacity,
    required this.availableSlots,
    this.baseFee,
    required this.supportsReservation,
  });

  factory ParkingLocationModel.fromJson(Map<String, dynamic> json) {
    return ParkingLocationModel(
      id: (json['id'] as num).toInt(),
      code: (json['code'] ?? '').toString(),
      name: (json['name'] ?? '').toString(),
      address: (json['address'] ?? '').toString(),
      city: (json['city'] ?? '').toString(),
      latitude: (json['latitude'] as num?)?.toDouble(),
      longitude: (json['longitude'] as num?)?.toDouble(),
      totalCapacity: (json['total_capacity'] as num?)?.toInt() ?? 0,
      availableSlots: (json['available_slots'] as num?)?.toInt() ?? 0,
      baseFee: (json['starting_price'] as num?)?.toInt() ?? (json['base_fee'] as num?)?.toInt(),
      supportsReservation: json['supports_reservation'] == true,
    );
  }
}

class ReservationModel {
  final int id;
  final String reservationCode;
  final String status;
  final String paymentStatus;
  final String plateNumber;
  final int totalAmount;
  final String? locationName;
  final String? slotCode;
  final String? scheduledStartAt;
  final String? scheduledEndAt;
  final String? qrPayload;

  const ReservationModel({
    required this.id,
    required this.reservationCode,
    required this.status,
    required this.paymentStatus,
    required this.plateNumber,
    required this.totalAmount,
    this.locationName,
    this.slotCode,
    this.scheduledStartAt,
    this.scheduledEndAt,
    this.qrPayload,
  });

  factory ReservationModel.fromJson(Map<String, dynamic> json) {
    final loc = json['location'] as Map<String, dynamic>?;
    final slot = json['parking_slot'] as Map<String, dynamic>?;
    return ReservationModel(
      id: (json['id'] as num).toInt(),
      reservationCode: (json['reservation_code'] ?? '').toString(),
      status: (json['status'] ?? '').toString(),
      paymentStatus: (json['payment_status'] ?? 'unpaid').toString(),
      plateNumber: (json['plate_number'] ?? '').toString(),
      totalAmount: (json['total_amount'] as num?)?.toInt() ?? 0,
      locationName: loc?['name'] as String?,
      slotCode: slot?['slot_code'] as String?,
      scheduledStartAt: json['scheduled_start_at'] as String?,
      scheduledEndAt: json['scheduled_end_at'] as String?,
      qrPayload: json['qr_payload'] as String?,
    );
  }
}

class PaymentModel {
  final int id;
  final String paymentReference;
  final int amount;
  final String status;
  final String gatewayProvider;
  final bool verifiedByWebhook;
  final String? paidAt;
  final String? expiresAt;
  final String? qrString;

  const PaymentModel({
    required this.id,
    required this.paymentReference,
    required this.amount,
    required this.status,
    required this.gatewayProvider,
    required this.verifiedByWebhook,
    this.paidAt,
    this.expiresAt,
    this.qrString,
  });

  factory PaymentModel.fromJson(Map<String, dynamic> json) {
    return PaymentModel(
      id: (json['id'] as num).toInt(),
      paymentReference: (json['payment_reference'] ?? '').toString(),
      amount: (json['amount'] as num?)?.toInt() ?? 0,
      status: (json['status'] ?? 'pending').toString(),
      gatewayProvider: (json['gateway_provider'] ?? 'sandbox').toString(),
      verifiedByWebhook: json['verified_by_webhook'] == true,
      paidAt: json['paid_at'] as String?,
      expiresAt: json['expires_at'] as String?,
      qrString: json['qr_string'] as String?,
    );
  }
}

class AppNotificationModel {
  final int id;
  final String category;
  final String priority;
  final String title;
  final String message;
  final bool isRead;
  final String? createdAt;
  final String? actionUrl;

  const AppNotificationModel({
    required this.id,
    required this.category,
    required this.priority,
    required this.title,
    required this.message,
    required this.isRead,
    this.createdAt,
    this.actionUrl,
  });

  factory AppNotificationModel.fromJson(Map<String, dynamic> json) {
    return AppNotificationModel(
      id: (json['id'] as num).toInt(),
      category: (json['category'] ?? 'system').toString(),
      priority: (json['priority'] ?? 'info').toString(),
      title: (json['title'] ?? '').toString(),
      message: (json['message'] ?? '').toString(),
      isRead: json['is_read'] == true,
      createdAt: json['created_at'] as String?,
      actionUrl: json['action_url'] as String?,
    );
  }
}

class DeviceDetailPayload {
  final IoTDeviceModel device;
  final List<Map<String, dynamic>> telemetry;
  final List<Map<String, dynamic>> logs;
  final List<GateCommandModel> commands;

  const DeviceDetailPayload({
    required this.device,
    required this.telemetry,
    required this.logs,
    required this.commands,
  });
}

class RemoteSupportPayload {
  final IoTDeviceModel device;
  final List<Map<String, dynamic>> errorHistory;
  final List<GateCommandModel> commandHistory;
  final List<Map<String, dynamic>> technicianNotes;

  const RemoteSupportPayload({
    required this.device,
    required this.errorHistory,
    required this.commandHistory,
    required this.technicianNotes,
  });
}
