<?php

namespace App\Services\IoT;

use App\Enums\AnprProcessingStatus;
use App\Enums\AnprReviewStatus;
use App\Enums\DeviceConnectionStatus;
use App\Enums\DeviceOperationalStatus;
use App\Models\AnprRecognition;
use App\Models\DeviceLog;
use App\Models\DeviceTelemetry;
use App\Models\GateEvent;
use App\Models\IoTDevice;

final class IoTWebPresenter
{
    public static function deviceTypeLabel(string $code): string
    {
        return config("iot.device_types.{$code}.label")
            ?? ucwords(str_replace('_', ' ', $code));
    }

    public static function vendorDevice(IoTDevice $device, ?DeviceTelemetry $latestTelemetry = null): array
    {
        $computedConn = $device->computedConnectionStatus();
        $opStatus = $device->operational_status instanceof DeviceOperationalStatus
            ? $device->operational_status->value
            : (string) $device->operational_status;

        $healthStatus = match ($opStatus) {
            'maintenance' => 'Maintenance',
            'fault', 'disabled', 'inactive', 'decommissioned' => 'Fault',
            default => $computedConn === DeviceConnectionStatus::Degraded ? 'Warning' : 'Healthy',
        };

        $meta = is_array($device->metadata_json) ? $device->metadata_json : [];
        $tel = $latestTelemetry ?? ($device->relationLoaded('telemetry') ? $device->telemetry->sortByDesc('id')->first() : null);

        $temp = $tel?->cpu_temp !== null ? (float) $tel->cpu_temp : 0.0;
        $rssi = $tel?->rssi !== null ? (int) $tel->rssi : 0;
        $voltage = $tel?->voltage !== null ? (float) $tel->voltage : null;

        return [
            'id' => (string) $device->id,
            'db_id' => $device->id,
            'vendor_id' => $device->vendor_id,
            'facility_id' => (string) $device->location_id,
            'facility_name' => $device->location?->name ?? 'Location #' . $device->location_id,
            'area_id' => isset($meta['area_id']) ? (string) $meta['area_id'] : null,
            'area_name' => $device->gate?->parkingArea?->name ?? ($meta['area_name'] ?? 'Site Zone'),
            'gate_id' => $device->gate_id,
            'associated_entity' => $device->gate
                ? "Gate {$device->gate->code} ({$device->gate->name})"
                : ($meta['associated_entity'] ?? 'Unlinked'),
            'device_code' => $device->device_code,
            'name' => $device->device_name,
            'description' => $device->description,
            'device_type' => $device->device_type,
            'device_type_label' => self::deviceTypeLabel($device->device_type),
            'manufacturer' => $meta['manufacturer'] ?? 'NusaPark Hardware',
            'model' => $meta['model'] ?? self::deviceTypeLabel($device->device_type),
            'serial_number' => $device->serial_number,
            'ip_address' => $device->local_ip ?? '-',
            'mac_address' => $device->mac_address ?? '-',
            'firmware_version' => $device->firmware_version ?? 'v1.0.0',
            'protocol' => $meta['protocol'] ?? 'HTTPS / REST',
            'connectivity' => ucfirst($computedConn->value),
            'connection_status' => $computedConn->value,
            'operational_status' => $opStatus,
            'health_status' => $healthStatus,
            'health_note' => $device->last_error_message
                ?: ($opStatus === 'maintenance' ? 'Under scheduled maintenance' : ($computedConn === DeviceConnectionStatus::Online ? 'Telemetry nominal' : 'Awaiting device heartbeat')),
            'last_heartbeat' => ($device->last_heartbeat_at ?? $device->last_seen_at)?->diffForHumans() ?? 'Never',
            'last_seen_iso' => ($device->last_heartbeat_at ?? $device->last_seen_at)?->toIso8601String(),
            'uptime_seconds' => (int) ($device->uptime_seconds ?? 0),
            'config_version' => (int) ($device->config_version ?? 1),
            'telemetry_data' => [
                'ping_ms' => $computedConn === DeviceConnectionStatus::Online ? 18 : ($computedConn === DeviceConnectionStatus::Degraded ? 220 : null),
                'temperature_c' => $temp,
                'cpu_load_pct' => $tel?->free_heap !== null ? max(5, min(95, 100 - (int) round($tel->free_heap / 4000))) : 0,
                'memory_usage_pct' => $tel?->free_heap !== null ? max(10, min(95, 100 - (int) round($tel->free_heap / 3500))) : 0,
                'rssi' => $rssi,
                'voltage' => $voltage,
                'sensor_state' => $tel?->sensor_state,
                'servo_angle' => $tel?->servo_angle,
                'metric_type' => $tel?->metric_type,
                'metric_value' => $tel?->metric_value,
            ],
        ];
    }

    public static function deviceLog(DeviceLog $log): array
    {
        $ts = ($log->logged_at ?? $log->created_at ?? now())->copy()->setTimezone('Asia/Jakarta');

        return [
            'id' => $log->id,
            'timestamp' => $ts->format('d M Y, H:i:s') . ' WIB',
            'device_code' => $log->iotDevice?->device_code ?? 'DEV-' . $log->iot_device_id,
            'event_type' => $log->event_type,
            'message' => $log->message,
            'severity' => strtolower((string) $log->log_level),
            'context' => $log->context_json ?? [],
        ];
    }

    public static function adminDevice(IoTDevice $device): array
    {
        $computedConn = $device->computedConnectionStatus();
        $opStatus = $device->operational_status instanceof DeviceOperationalStatus
            ? $device->operational_status->value
            : (string) $device->operational_status;

        $meta = is_array($device->metadata_json) ? $device->metadata_json : [];
        $tel = $device->relationLoaded('telemetry') ? $device->telemetry->sortByDesc('id')->first() : null;
        $logs = $device->relationLoaded('logs') ? $device->logs->sortByDesc('id')->take(8) : collect();

        $lastRef = $device->last_heartbeat_at ?? $device->last_seen_at;
        $secondsAgo = $lastRef ? (int) $lastRef->diffInSeconds(now(), false) : null;
        $freshness = match (true) {
            $secondsAgo === null => 'unknown',
            $secondsAgo <= 300 => 'fresh',
            $secondsAgo <= 1800 => 'delayed',
            default => 'stale',
        };

        $health = match ($opStatus) {
            'maintenance' => 'Maintenance',
            'fault', 'disabled', 'inactive', 'decommissioned' => 'Fault',
            default => $computedConn === DeviceConnectionStatus::Degraded ? 'Attention Required' : 'Operational',
        };

        return [
            'id' => (string) $device->id,
            'db_id' => $device->id,
            'code' => $device->device_code,
            'name' => $device->device_name,
            'type' => self::deviceTypeLabel($device->device_type),
            'type_slug' => $device->device_type,
            'model' => $meta['model'] ?? self::deviceTypeLabel($device->device_type),
            'serial_number' => $device->serial_number,
            'vendor_id' => (string) $device->vendor_id,
            'vendor_name' => $device->vendor?->name ?? 'NusaPark Vendor',
            'location_id' => (string) $device->location_id,
            'location_name' => $device->location?->name ?? 'Location #' . $device->location_id,
            'location_city' => $device->location?->city ?? 'Indonesia',
            'zone' => $device->gate ? "Gate {$device->gate->code}" : ($meta['associated_entity'] ?? 'Site General'),
            'ip_address' => $device->local_ip ?? '-',
            'mac_address' => $device->mac_address ?? '-',
            'protocol' => $meta['protocol'] ?? 'HTTPS / REST',
            'firmware_version' => $device->firmware_version ?? 'v1.0.0',
            'connectivity' => ucfirst($computedConn->value),
            'health' => $health,
            'operational_status' => $opStatus,
            'is_maintenance' => $opStatus === 'maintenance',
            'ping_ms' => $computedConn === DeviceConnectionStatus::Online ? 18 : ($computedConn === DeviceConnectionStatus::Degraded ? 220 : null),
            'last_heartbeat_at' => $lastRef
                ? $lastRef->copy()->setTimezone('Asia/Jakarta')->format('d M Y, H:i:s') . ' WIB'
                : 'Never',
            'heartbeat_seconds_ago' => $secondsAgo,
            'freshness' => $freshness,
            'error_code' => $device->last_error_message ? 'ERR_DEVICE_ALERT' : 'ERR_NONE',
            'error_message' => $device->last_error_message ?? 'Nominal operation',
            'telemetry' => [
                'cpu_load' => $tel?->free_heap !== null ? max(5, min(95, 100 - (int) round($tel->free_heap / 4000))) : null,
                'temp_c' => $tel?->cpu_temp !== null ? (float) $tel->cpu_temp : null,
                'packet_loss' => $computedConn === DeviceConnectionStatus::Online ? 0.0 : null,
                'uptime_days' => $device->uptime_seconds !== null ? round($device->uptime_seconds / 86400, 2) : null,
            ],
            'recent_events' => $logs->map(fn (DeviceLog $l) => [
                'category' => strtoupper($l->event_type),
                'timestamp' => ($l->logged_at ?? $l->created_at ?? now())->copy()->setTimezone('Asia/Jakarta')->format('d M H:i:s'),
                'summary' => $l->message,
                'severity' => in_array($l->log_level, ['error', 'critical'], true) ? 'critical' : ($l->log_level === 'warning' ? 'warning' : 'info'),
            ])->values()->all(),
        ];
    }

    public static function vendorAnprCamera(IoTDevice $device, ?int $todayReadsCount = null): array
    {
        $conn = $device->computedConnectionStatus();
        $opStatus = $device->operational_status instanceof DeviceOperationalStatus
            ? $device->operational_status->value
            : (string) $device->operational_status;

        $readsToday = $todayReadsCount ?? $device->gateEvents()
            ->whereDate('occurred_at', now()->toDateString())
            ->count();

        return [
            'id' => (string) $device->id,
            'camera_code' => $device->device_code,
            'name' => $device->device_name,
            'facility_id' => (string) $device->location_id,
            'facility_name' => $device->location?->name ?? 'Location #' . $device->location_id,
            'gate_id' => $device->gate_id ? (string) $device->gate_id : null,
            'gate_code' => $device->gate?->code ?? 'UNLINKED',
            'direction' => $device->gate?->direction ?? 'entry',
            'direction_label' => ucfirst((string) ($device->gate?->direction ?? 'entry')),
            'connectivity' => ucfirst($conn->value),
            'health_status' => $opStatus === 'maintenance' ? 'Maintenance' : ($conn === DeviceConnectionStatus::Online ? 'Healthy' : 'Warning'),
            'ip_address' => $device->local_ip ?? '-',
            'firmware_version' => $device->firmware_version ?? 'v1.0.0',
            'last_heartbeat' => ($device->last_heartbeat_at ?? $device->last_seen_at)?->diffForHumans() ?? 'Never',
            'today_reads_count' => $readsToday,
        ];
    }

    public static function vendorAnprEvent(GateEvent $event): array
    {
        $payload = is_array($event->payload_json) ? $event->payload_json : [];
        $ts = ($event->occurred_at ?? $event->created_at ?? now())->copy()->setTimezone('Asia/Jakarta');
        $plate = $event->plate_number;
        $conf = $event->confidence_score !== null ? (float) $event->confidence_score : null;

        $outcome = match (true) {
            $event->event_type === 'processing_failed' => 'Processing Failed',
            empty($plate) && $event->event_type === 'no_plate' => 'No Plate Detected',
            empty($plate) => 'Unreadable',
            default => 'Recognized',
        };

        $reviewStatus = $payload['review_status']
            ?? ($conf !== null && $conf >= 90 ? 'Verified' : 'Pending Review');

        return [
            'id' => (string) $event->id,
            'db_id' => $event->id,
            'event_uuid' => 'ANPR-' . str_pad((string) $event->id, 6, '0', STR_PAD_LEFT),
            'facility_id' => (string) $event->location_id,
            'facility_name' => $event->location?->name ?? 'Location #' . $event->location_id,
            'gate_id' => (string) $event->gate_id,
            'gate_code' => $event->gate?->code ?? 'GATE',
            'lane_name' => $event->gate?->lane_name ?? ($event->gate?->name ?? 'Main Lane'),
            'direction' => $event->gate?->direction ?? 'entry',
            'direction_label' => ucfirst((string) ($event->gate?->direction ?? 'entry')),
            'camera_id' => $event->iot_device_id ? (string) $event->iot_device_id : '0',
            'camera_code' => $event->iotDevice?->device_code ?? 'CAM-01',
            'timestamp' => $ts->format('d M Y, H:i:s'),
            'occurred_ts' => $ts->timestamp,
            'occurred_date' => $ts->format('Y-m-d'),
            'time_ago' => $ts->diffForHumans(),
            'processing_status' => $event->event_type === 'processing_failed' ? 'failed' : ($event->event_type === 'anpr_capture' ? 'completed' : 'needs_review'),
            'recognized_plate' => $plate,
            'original_recognized_plate' => $payload['original_plate'] ?? $plate,
            'plate_type' => $payload['plate_type'] ?? 'Private Vehicle',
            'vehicle_type' => $payload['vehicle_type'] ?? 'Car',
            'vehicle_color' => $payload['vehicle_color'] ?? '-',
            'confidence_score' => $conf,
            'confidence_level' => $conf === null ? 'N/A' : ($conf >= 90 ? 'HIGH' : ($conf >= 75 ? 'MEDIUM' : 'LOW')),
            'outcome' => $outcome,
            'review_status' => $reviewStatus,
            'reviewed_by' => $payload['reviewed_by'] ?? null,
            'review_notes' => $payload['review_reason'] ?? null,
            'image_path' => $event->image_path,
            'image_url' => null,
            'crop_coordinates' => $payload['crop_coordinates'] ?? null,
        ];
    }

    public static function vendorAnprRecognition(AnprRecognition $rec): array
    {
        $ts = ($rec->capture?->captured_at ?? $rec->created_at ?? now())->copy()->setTimezone('Asia/Jakarta');
        $conf = $rec->confidence_score !== null ? (float) $rec->confidence_score : null;
        $procStatus = $rec->processing_status instanceof AnprProcessingStatus
            ? $rec->processing_status->value
            : (string) $rec->processing_status;
        $revEnum = $rec->review_status instanceof AnprReviewStatus
            ? $rec->review_status
            : AnprReviewStatus::tryFrom((string) $rec->review_status);

        $outcome = match (true) {
            $procStatus === 'failed' => 'Processing Failed',
            empty($rec->normalized_plate) => 'No Plate Detected',
            $procStatus === 'needs_review' => 'Unreadable',
            default => 'Recognized',
        };

        $reviewLabel = match ($revEnum) {
            AnprReviewStatus::AutoVerified, AnprReviewStatus::Approved => 'Verified',
            AnprReviewStatus::Corrected => 'Manually Corrected',
            AnprReviewStatus::Rejected => 'Flagged',
            default => 'Pending Review',
        };

        $hasImage = $rec->capture && $rec->capture->deleted_file_at === null;
        $rawMeta = is_array($rec->raw_result_json) ? $rec->raw_result_json : [];

        return [
            'id' => 'rec-' . $rec->id,
            'db_id' => $rec->id,
            'recognition_id' => $rec->id,
            'gate_event_id' => $rec->gate_event_id,
            'event_uuid' => 'REC-' . str_pad((string) $rec->id, 6, '0', STR_PAD_LEFT),
            'facility_id' => (string) $rec->location_id,
            'facility_name' => $rec->location?->name ?? 'Location #' . $rec->location_id,
            'gate_id' => $rec->gate_id ? (string) $rec->gate_id : '0',
            'gate_code' => $rec->gate?->code ?? 'UNLINKED',
            'lane_name' => $rec->gate?->lane_name ?? ($rec->gate?->name ?? 'Main Lane'),
            'direction' => $rec->gate?->direction ?? 'entry',
            'direction_label' => ucfirst((string) ($rec->gate?->direction ?? 'entry')),
            'camera_id' => (string) $rec->iot_device_id,
            'camera_code' => $rec->iotDevice?->device_code ?? 'CAM-01',
            'timestamp' => $ts->format('d M Y, H:i:s'),
            'occurred_ts' => $ts->timestamp,
            'occurred_date' => $ts->format('Y-m-d'),
            'time_ago' => $ts->diffForHumans(),
            'processing_status' => $procStatus,
            'provider_name' => $rec->provider_name,
            'is_simulated' => (bool) $rec->is_simulated,
            'recognized_plate' => $rec->normalized_plate,
            'original_recognized_plate' => $rec->raw_plate,
            'plate_type' => $rec->vehicle ? 'Registered Vehicle' : 'Private Vehicle',
            'vehicle_type' => ucfirst((string) ($rawMeta['vehicle_type'] ?? ($rec->vehicle?->type ?? 'Car'))),
            'vehicle_color' => $rec->vehicle?->color ?? '-',
            'confidence_score' => $conf,
            'confidence_level' => $conf === null ? 'N/A' : ($conf >= 85 ? 'HIGH' : ($conf >= 65 ? 'MEDIUM' : 'LOW')),
            'outcome' => $outcome,
            'review_status' => $reviewLabel,
            'reviewed_by' => $rec->reviewedByUser?->name,
            'review_notes' => $rec->review_notes ?? $rec->error_message,
            'image_path' => $rec->capture?->image_path,
            'image_url' => $hasImage ? route('vendor.anpr.recognition.image', $rec->id) : null,
            'crop_coordinates' => null,
        ];
    }
}
