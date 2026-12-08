export type EnvironmentMode = 'development' | 'production';
export type AppTheme = 'dark' | 'light';

export type NavSectionId =
  | 'overview'
  | 'devices'
  | 'gates'
  | 'anpr'
  | 'network'
  | 'integrations'
  | 'api-monitor'
  | 'event-logs'
  | 'remote-support'
  | 'settings';

export interface AuthUser {
  id: number;
  name: string;
  email: string;
  status?: string;
  role: string;
  roles: string[];
  permissions: string[];
  active_vendor_id: number | null;
  authorized_vendor_ids?: number[];
}

export interface LoginResponseData {
  user: AuthUser;
  token: string;
  token_type: string;
  expires_at: string | null;
  abilities: string[];
}

export interface ApiMeta {
  current_page?: number;
  last_page?: number;
  per_page?: number;
  total?: number;
  refresh_mode?: 'polling' | 'websocket';
  polling_interval_seconds?: number;
  updated_at?: string;
}

export interface ApiEnvelope<T> {
  status: 'success' | 'error' | 'pending_review';
  message?: string;
  error_code?: string;
  data: T;
  meta?: ApiMeta;
}

export interface OverviewKpis {
  total_locations: number;
  total_gates: number;
  total_devices: number;
  devices_online: number;
  devices_offline: number;
  devices_maintenance: number;
  gates_active: number;
  gates_faulty: number;
  active_vehicles_parked: number;
  transactions_today: number;
  revenue_today: number;
  system_errors_24h: number;
}

export interface RecentActivityItem {
  id: string;
  type: string;
  category: string;
  severity: 'info' | 'success' | 'warning' | 'critical' | string;
  source: string;
  location_name: string | null;
  summary: string;
  occurred_at: string | null;
}

export interface OverviewPayload {
  kpis: OverviewKpis;
  recent_activities: RecentActivityItem[];
}

export interface IoTDeviceItem {
  id: number;
  vendor_id: number;
  location_id: number | null;
  gate_id: number | null;
  device_code: string;
  device_name: string;
  description?: string | null;
  device_type: string;
  serial_number: string;
  connection_status: 'online' | 'offline' | string;
  reported_connection_status?: string | null;
  operational_status: 'active' | 'maintenance' | 'disabled' | 'decommissioned' | string;
  is_online: boolean;
  last_seen_at: string | null;
  last_heartbeat_at: string | null;
  heartbeat_interval_seconds: number;
  firmware_version: string | null;
  uptime_seconds: number | null;
  local_ip: string | null;
  mac_address: string | null;
  config_version?: number | null;
  last_error_message: string | null;
  vendor?: { id: number; name: string | null } | null;
  location?: { id: number; name: string; code: string } | null;
  gate?: { id: number; code: string; name: string; direction: string } | null;
  type?: { id: number; code: string; name: string; category: string } | null;
}

export interface DeviceTelemetryRecord {
  id: number;
  rssi_dbm?: number | null;
  temperature_c?: number | null;
  free_heap_bytes?: number | null;
  uptime_seconds?: number | null;
  payload?: Record<string, unknown>;
  recorded_at: string;
}

export interface DeviceLogRecord {
  id: number;
  log_level: string;
  event_type: string;
  message: string;
  context?: Record<string, unknown>;
  logged_at: string;
}

export interface GateCommandRecord {
  id: number;
  command_uuid: string;
  vendor_id: number;
  location_id: number;
  gate_id: number;
  iot_device_id: number | null;
  command_type: string;
  source: string | null;
  reason: string | null;
  status: 'pending' | 'queued' | 'delivered' | 'acknowledged' | 'executing' | 'executed' | 'failed' | 'expired' | 'cancelled' | string;
  error_message: string | null;
  issued_at: string | null;
  executed_at: string | null;
  expires_at: string | null;
}

export interface DeviceDetailPayload {
  device: IoTDeviceItem;
  credentials: Array<{
    id: number;
    identifier: string;
    auth_type: string;
    secret_prefix: string;
    is_active: boolean;
    last_used_at: string | null;
  }>;
  latest_telemetry: DeviceTelemetryRecord[];
  recent_logs: DeviceLogRecord[];
}

export interface GateControlItem {
  id: number;
  vendor_id: number;
  vendor_name: string | null;
  location_id: number;
  location_name: string | null;
  gate_code: string;
  gate_name: string;
  direction: 'entry' | 'exit' | string;
  operational_status: string;
  connection_status: string;
  barrier_state: string;
  components: {
    esp32_status: string;
    servo_status: string;
    camera_status: string;
    sensor_status: string;
  };
  device: {
    id: number;
    device_code: string;
    device_name: string;
    firmware_version: string | null;
    last_heartbeat_at: string | null;
  } | null;
  latest_command: GateCommandRecord | null;
  recent_sessions: Array<{
    id: number;
    session_code: string;
    plate_number: string;
    vehicle_type: string;
    status: string;
    entered_at: string | null;
    exited_at: string | null;
  }>;
}

export interface AnprRecognitionItem {
  id: number;
  recognition_uuid: string;
  vendor_id: number;
  location_id: number;
  gate_id: number | null;
  iot_device_id: number | null;
  raw_plate: string | null;
  normalized_plate: string | null;
  plate_key: string | null;
  pattern_valid: boolean;
  confidence_score: number | null;
  confidence_tier: string | null;
  processing_status: string;
  processing_time_ms: number | null;
  provider_name: string | null;
  is_simulated: boolean;
  review_status: string;
  review_notes: string | null;
  error_message: string | null;
  image_url: string | null;
  location?: { id: number; code: string; name: string } | null;
  gate?: { id: number; code: string; name: string; direction: string } | null;
  device?: { id: number; device_code: string; device_name: string } | null;
  parking_session?: {
    id: number;
    session_code: string;
    status: string;
    plate_number: string;
    entered_at: string | null;
  } | null;
  created_at: string;
}

export interface RouterAdapterStatus {
  adapter: string;
  display_name: string;
  configured: boolean;
  status: 'not_configured' | 'connected' | 'error';
  notes: string;
}

export interface NetworkOverviewPayload {
  server_status: 'online' | 'degraded' | 'offline';
  api_status: 'healthy' | 'degraded' | 'unreachable';
  db_latency_ms: number;
  online_devices: number;
  offline_devices: number;
  device_nodes: Array<{
    id: number;
    device_code: string;
    device_name: string;
    device_type: string;
    location_name: string | null;
    gate_name: string | null;
    local_ip: string | null;
    mac_address: string | null;
    connection_status: string;
    last_heartbeat_at: string | null;
    last_error_message: string | null;
  }>;
  disturbance_history: Array<{
    id: number;
    event_type: string;
    severity: string;
    location_name: string | null;
    device_code: string | null;
    message: string;
    occurred_at: string | null;
  }>;
  router_adapters: RouterAdapterStatus[];
}

export type LegacyAdapterType =
  | 'rest_api'
  | 'webhook'
  | 'readonly_db'
  | 'csv_sync'
  | 'local_gateway_agent';

export interface LegacyIntegrationItem {
  id: number;
  vendor_id: number;
  vendor_name: string | null;
  location_id: number | null;
  location_name: string | null;
  integration_code: string;
  name: string;
  provider_type: string;
  adapter_type: LegacyAdapterType;
  endpoint_url: string | null;
  has_credential: boolean;
  config: Record<string, unknown>;
  status: 'active' | 'inactive' | 'testing' | 'error';
  last_synced_at: string | null;
  last_error: string | null;
  created_at: string | null;
}

export interface LegacyIntegrationLogItem {
  id: number;
  direction: string;
  event_type: string;
  http_status: number | null;
  status: string;
  error_message: string | null;
  duration_ms: number | null;
  logged_at: string | null;
}

export interface ApiMonitorRecord {
  id: string;
  endpoint: string;
  method: string;
  status_code: number;
  response_time_ms: number | null;
  source: string;
  device_type: string;
  error: string | null;
  timestamp: string | null;
}

export interface SystemEventItem {
  id: number;
  event_uuid: string;
  event_type: string;
  source: string;
  category: string;
  priority: string;
  vendor_id: number | null;
  location_id: number | null;
  iot_device_id: number | null;
  related_type: string | null;
  related_id: string | null;
  payload: Record<string, unknown>;
  processing_status: string;
  attempts: number;
  last_error: string | null;
  occurred_at: string | null;
  created_at: string | null;
}

export interface RemoteSupportPayload {
  device: {
    id: number;
    device_code: string;
    device_name: string;
    device_type: string;
    connection_status: string;
    operational_status: string;
    firmware_version: string | null;
    local_ip: string | null;
    last_heartbeat_at: string | null;
    location_name: string | null;
    gate_name: string | null;
  };
  error_history: DeviceLogRecord[];
  command_history: GateCommandRecord[];
  technician_notes: Array<{
    id: number;
    note: string;
    resolution_status: 'open' | 'investigating' | 'resolved';
    author_name: string;
    logged_at: string | null;
  }>;
  security_policy: {
    remote_shell_enabled: boolean;
    remote_desktop_enabled: boolean;
    requires_backend_command_approval: boolean;
  };
}

export interface DesktopSettings {
  environment: EnvironmentMode;
  devApiBaseUrl: string;
  prodApiBaseUrl: string;
  timeoutMs: number;
  pollingIntervalSeconds: number;
  theme: AppTheme;
  desktopNotificationsEnabled: boolean;
}
