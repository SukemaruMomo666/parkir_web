import { apiClient } from './apiClient';
import type {
  ApiEnvelope,
  DeviceDetailPayload,
  GateCommandRecord,
  IoTDeviceItem,
} from '../types';

export interface DeviceFilters {
  connection_status?: string;
  operational_status?: string;
  device_type?: string;
  vendor_id?: number | string;
  location_id?: number | string;
  q?: string;
  per_page?: number;
}

export const DeviceService = {
  async listDevices(filters: DeviceFilters = {}): Promise<ApiEnvelope<IoTDeviceItem[]>> {
    return apiClient.get<ApiEnvelope<IoTDeviceItem[]>>('/iot/devices', {
      connection_status: filters.connection_status,
      operational_status: filters.operational_status,
      device_type: filters.device_type,
      vendor_id: filters.vendor_id,
      location_id: filters.location_id,
      q: filters.q,
      per_page: filters.per_page ?? 50,
    });
  },

  async getDeviceDetail(id: number): Promise<ApiEnvelope<DeviceDetailPayload>> {
    return apiClient.get<ApiEnvelope<DeviceDetailPayload>>(`/iot/devices/${id}`);
  },

  async getDeviceCommands(id: number): Promise<ApiEnvelope<GateCommandRecord[]>> {
    return apiClient.get<ApiEnvelope<GateCommandRecord[]>>(`/control-center/devices/${id}/commands`);
  },
};
