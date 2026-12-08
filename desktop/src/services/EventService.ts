import { apiClient } from './apiClient';
import type {
  ApiEnvelope,
  ApiMonitorRecord,
  RemoteSupportPayload,
  SystemEventItem,
} from '../types';

export const EventService = {
  async listSystemEvents(filters: {
    event_type?: string;
    category?: string;
    priority?: string;
    processing_status?: string;
    per_page?: number;
  } = {}): Promise<ApiEnvelope<SystemEventItem[]>> {
    return apiClient.get<ApiEnvelope<SystemEventItem[]>>('/events', {
      event_type: filters.event_type,
      category: filters.category,
      priority: filters.priority,
      processing_status: filters.processing_status,
      per_page: filters.per_page ?? 30,
    });
  },

  async listApiMonitor(filters: {
    q?: string;
    method?: string;
    status_code?: string;
    device_type?: string;
  } = {}): Promise<ApiEnvelope<ApiMonitorRecord[]>> {
    return apiClient.get<ApiEnvelope<ApiMonitorRecord[]>>('/control-center/api-monitor', filters);
  },

  async getRemoteSupportDevice(deviceId: number): Promise<ApiEnvelope<RemoteSupportPayload>> {
    return apiClient.get<ApiEnvelope<RemoteSupportPayload>>(
      `/control-center/remote-support/devices/${deviceId}`
    );
  },

  async addTechnicianNote(
    deviceId: number,
    payload: { note: string; resolution_status: 'open' | 'investigating' | 'resolved' }
  ): Promise<ApiEnvelope<RemoteSupportPayload['technician_notes'][number]>> {
    return apiClient.post<ApiEnvelope<RemoteSupportPayload['technician_notes'][number]>>(
      `/control-center/remote-support/devices/${deviceId}/notes`,
      payload
    );
  },
};
