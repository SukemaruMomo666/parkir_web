import { apiClient, getApiBaseUrl } from './apiClient';
import type { AnprRecognitionItem, ApiEnvelope } from '../types';
import { secureTokenStorage } from '../utils/secureTokenStorage';

export interface AnprFilters {
  plate?: string;
  processing_status?: string;
  review_status?: string;
  location_id?: number | string;
  gate_id?: number | string;
  per_page?: number;
}

export const AnprService = {
  async listRecognitions(filters: AnprFilters = {}): Promise<ApiEnvelope<AnprRecognitionItem[]>> {
    return apiClient.get<ApiEnvelope<AnprRecognitionItem[]>>('/anpr/recognitions', {
      plate: filters.plate,
      processing_status: filters.processing_status,
      review_status: filters.review_status,
      location_id: filters.location_id,
      gate_id: filters.gate_id,
      per_page: filters.per_page ?? 30,
    });
  },

  async getRecognition(id: number): Promise<ApiEnvelope<AnprRecognitionItem>> {
    return apiClient.get<ApiEnvelope<AnprRecognitionItem>>(`/anpr/recognitions/${id}`);
  },

  async reviewRecognition(
    id: number,
    payload: {
      action: 'approve' | 'correct' | 'reject';
      corrected_plate?: string;
      review_notes: string;
      trigger_entry?: boolean;
    }
  ): Promise<ApiEnvelope<{ recognition: AnprRecognitionItem }>> {
    return apiClient.post<ApiEnvelope<{ recognition: AnprRecognitionItem }>>(
      `/anpr/recognitions/${id}/review`,
      payload
    );
  },

  async getVehicleHistory(plate: string): Promise<ApiEnvelope<AnprRecognitionItem[]>> {
    return apiClient.get<ApiEnvelope<AnprRecognitionItem[]>>(
      `/anpr/vehicles/${encodeURIComponent(plate)}`
    );
  },

  async fetchAuthorizedImageObjectUrl(recognitionId: number): Promise<string | null> {
    const token = await secureTokenStorage.loadToken();
    const res = await fetch(`${getApiBaseUrl()}/anpr/recognitions/${recognitionId}/image`, {
      headers: token ? { Authorization: `Bearer ${token}` } : {},
    });
    if (!res.ok) return null;
    const blob = await res.blob();
    return URL.createObjectURL(blob);
  },
};
